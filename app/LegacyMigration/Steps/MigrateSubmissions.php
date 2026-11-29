<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\Files\DocumentRule;
use App\LegacyMigration\FormsV1\FormV1;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\SubmissionAnswers;
use App\LegacyMigration\Submissions\SubmissionLookups;
use App\LegacyMigration\Submissions\SubmissionRow;
use App\LegacyMigration\Submissions\SubmissionTimes;
use App\LegacyMigration\Submissions\SubmitAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan v1 dalam keadaan akhirnya (ADR 0020 butir 4) pada Form v1 jenisnya. Isian masuk form_field_responses,
 * proposal disalin, pengajuan terkirim mendapat entri audit submit (W7). BR-SM-01: duplikat aktif v1 tetap masuk; BR-FE-35: label
 * terkirim = FormV1::labels. Status tanpa transitionTo() (keadaan akhir).
 */
final class MigrateSubmissions implements Step
{
    public const NAME = 'pengajuan';

    /** @var array<int, FormV1|null> */
    private array $forms = [];

    private SubmissionLookups $lookups;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $this->forms = [];
        $this->lookups = SubmissionLookups::load($context);
        [$total, $written, $audited] = [0, 0, 0];
        foreach ($context->source->table('submissions')->orderBy('id')->get()->chunk(ChunkedCopy::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of('submissions', $raw), $chunk->all());
            $plans = array_filter(array_map(fn (LegacyRow $original): ?array => $this->plan($context, $original), $originals));
            $audited += $this->flush($context, array_values($plans));
            $context->archive->archive('submissions', $originals);
            $total += count($originals);
            $written += count($plans);
        }
        $context->report->count(new RowCount(self::NAME, 'submissions', $total, 'form_submissions', $written));
        $context->report->count(new RowCount(self::NAME, 'submissions', $audited, 'activity_log', $audited));
    }

    /**
     * @return array{legacy: int, row: array<string, int|string|bool|CarbonImmutable|null>, form: FormV1, answers: array<string, string>, times: SubmissionTimes, submitter: int|null}|null
     */
    private function plan(MigrationContext $context, LegacyRow $original): ?array
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $row = $context->rules->apply($original);
        $form = $this->form($context, $row);
        $refs = $this->references($context, $row);
        $status = $this->status($context, $row);
        if ($form === null || $refs === null || $status === null) {
            return null;
        }
        $times = $this->lookups->times($row);
        if ($times->derivedFrom !== null) {
            $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, 'submissions', $row->id(), "created_at kosong, diturunkan dari {$times->derivedFrom}"));
        }

        // BR-SM-02 — Skema wajib: seperti wizard v2 (FieldAnswerWriter), pilihannya tersimpan sebagai isian dan di kolom.
        $answers = [...$this->answers($context, $row), 'skema' => (string) $refs['scheme']];

        return ['legacy' => $row->id(), 'form' => $form, 'answers' => $answers, 'times' => $times,
            'submitter' => $status['is_submitted'] ? $refs['user'] : null,
            'row' => [...SubmissionRow::of($row, $form, $refs, $status), 'created_at' => $times->created, 'updated_at' => $times->updated]];
    }

    /**
     * @return array{period: int, scheme: int, user: int}|null
     */
    private function references(MigrationContext $context, LegacyRow $row): ?array
    {
        $period = $this->reference($context, $row, 'submission_period_id', 'submission_periods');
        $scheme = $this->reference($context, $row, 'scheme_id', 'schemes');
        $profile = $this->reference($context, $row, 'user_profile_id', 'user_profiles');
        $user = $profile === null ? null : $this->lookups->user($profile);

        return $period === null || $scheme === null || $user === null ? null : ['period' => $period, 'scheme' => $scheme, 'user' => $user];
    }

    /**
     * @return array{status: string, is_submitted: bool, derived: bool}|null
     */
    private function status(MigrationContext $context, LegacyRow $row): ?array
    {
        $v2 = $this->lookups->status($row);
        if ($v2 === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::UnknownStatus, 'submissions', $row->id(), 'kombinasi status dan is_submitted tidak dikenal, pengajuan dilewati'));
        } elseif ($v2['derived']) {
            $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, 'submissions', $row->id(), 'Disetujui tanpa is_submitted, ditulis terkirim'));
        }

        return $v2;
    }

    /**
     * @return array<string, string>
     */
    private function answers(MigrationContext $context, LegacyRow $row): array
    {
        foreach (SubmissionAnswers::invalidMoney($row) as $column) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submissions', $row->id(), "{$column} bukan rupiah bulat"));
        }

        return SubmissionAnswers::of(
            $row,
            $this->lookups->focus($row),
            $this->lookups->level($row),
            $context->files->import(self::NAME, $row, 'proposal_file_path', new DocumentRule),
        );
    }

    private function form(MigrationContext $context, LegacyRow $row): ?FormV1
    {
        $type = $row->int('submission_type_id');
        if (!array_key_exists($type, $this->forms)) {
            $this->forms[$type] = $context->ids->find('submission_types', $type, 'form_phases') === null ? null : FormV1Structure::forType($type);
        }
        if ($this->forms[$type] === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submissions', $row->id(), "jenis pengajuan #{$type} tidak dimigrasikan, pengajuan dilewati"));
        }

        return $this->forms[$type];
    }

    private function reference(MigrationContext $context, LegacyRow $row, string $column, string $table): ?int
    {
        $source = $row->nullableInt($column);
        $target = $source === null ? null : $context->ids->find($table, $source, $table);
        if ($target === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submissions', $row->id(), "{$column} tidak dimigrasikan, pengajuan dilewati"));
        }

        return $target;
    }

    /**
     * @param  list<array{legacy: int, row: array<string, int|string|bool|CarbonImmutable|null>, form: FormV1, answers: array<string, string>, times: SubmissionTimes, submitter: int|null}>  $plans
     * @return int entri audit submit yang ditulis
     */
    private function flush(MigrationContext $context, array $plans): int
    {
        DB::table('form_submissions')->insert(array_column($plans, 'row'));
        $created = [];
        foreach (DB::table('form_submissions')->whereIn('legacy_id', array_column($plans, 'legacy'))->get(['id', 'legacy_id']) as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $created[$row->int('legacy_id')] = $row->id();
        }
        $context->ids->recordMany('submissions', 'form_submissions', $created);
        $responses = [];
        $audits = [];
        foreach ($plans as $plan) {
            [$id, $times] = [$created[$plan['legacy']], $plan['times']];
            foreach ($plan['answers'] as $key => $value) {
                $responses[] = ['form_submission_id' => $id, 'form_field_id' => $plan['form']->fieldIds[$key], 'value' => $value, 'created_at' => $times->created, 'updated_at' => $times->updated];
            }
            if ($plan['submitter'] !== null) {
                $audits[] = SubmitAudit::row($id, $plan['submitter'], $plan['legacy'], $times->created);
            }
        }
        foreach (array_chunk($responses, ChunkedCopy::BATCH) as $batch) {
            DB::table('form_field_responses')->insert($batch);
        }
        $audits === [] || DB::table('activity_log')->insert($audits);

        return count($audits);
    }
}
