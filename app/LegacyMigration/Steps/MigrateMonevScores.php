<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\Evaluations\MonevForms;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Monev\MonevAnswers;
use App\LegacyMigration\Monev\MonevLookups;
use App\LegacyMigration\Monev\MonevSeats;
use App\LegacyMigration\Monev\MonevValues;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Reviews\SheetWriter;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian monev v1: satu kursi per baris submission_monevs pada laporan anaknya, dengan lembar jawaban kuesioner dan
 * Hasil Monev v1 (keputusan builder 5). BR-MON-09 — lembar terkirim langsung terbaca peneliti, seperti di v2.
 */
final class MigrateMonevScores implements Step
{
    public const NAME = 'penilaian-monev';

    private const RESULTS = ['Lolos', 'Tidak Lolos'];

    private const NOT_SCORED = 'Belum Dimonev';

    /** @var array<int, string> id status v1 => nama */
    private array $statuses = [];

    /** @var array<int, array{period: ?int, step: ?int, created: CarbonImmutable}> */
    private array $reports = [];

    private MonevForms $forms;

    private MonevLookups $lookups;

    private MonevAnswers $builder;

    private SheetWriter $sheets;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        foreach (ArchivedRows::read($context, 'submission_monev_statuses') as $status) {
            $this->statuses[$status->id()] = trim($status->string('nama'));
        }
        $rows = self::rows($context, 'submission_monevs');
        $answers = [];
        foreach (self::rows($context, 'answers') as $answer) {
            $answers[$answer->int('submission_monev_id')][] = $answer;
        }
        $this->forms = MonevForms::load($context);
        $this->lookups = MonevLookups::load($context);
        $this->builder = new MonevAnswers($context, $this->forms, $this->lookups, new MonevValues($context, $this->lookups));
        $this->sheets = SheetWriter::load();
        $this->reports = self::reports();

        $seats = MonevSeats::group($rows, $context);
        foreach ($seats as $seat) {
            $this->writeSeat($context, $seat, $answers[$seat['winner']->id()] ?? []);
        }
        $written = $this->sheets->flush();
        $this->sheets->pins->write();

        $context->report->count(new RowCount(self::NAME, 'submission_monevs', count($rows), 'submission_reviewers', count($seats)));
        $context->report->count(new RowCount(self::NAME, 'answers', array_sum(array_map('count', $answers)), 'review_form_field_responses', $written));
    }

    /**
     * @param  array{winner: LegacyRow, losers: list<int>, report: int, reviewer: int}  $seat
     * @param  list<LegacyRow>  $answers
     */
    private function writeSeat(MigrationContext $context, array $seat, array $answers): void
    {
        $row = $seat['winner'];
        $byVersion = $this->scores($context, $row, $answers);
        $created = $row->utcDateTime('created_at') ?? $this->reports[$seat['report']]['created'];
        $seatId = DB::table('submission_reviewers')->insertGetId([
            'form_submission_id' => $seat['report'], 'reviewer_id' => $seat['reviewer'], 'status' => 'active',
            'evaluation_status' => $byVersion === [] ? 'pending' : 'completed', 'created_at' => $created, 'updated_at' => $row->utcDateTime('updated_at') ?? $created,
        ]);
        $context->ids->recordMany('submission_monevs', 'submission_reviewers', array_fill_keys([$row->id(), ...$seat['losers']], $seatId));
        $byVersion === [] || $this->sheets->write($seatId, $created, $byVersion, $this->reports[$seat['report']]);
    }

    /**
     * @param  list<LegacyRow>  $answers
     * @return array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}>
     */
    private function scores(MigrationContext $context, LegacyRow $row, array $answers): array
    {
        $status = $this->statuses[$row->nullableInt('submission_monev_status_id') ?? 0] ?? '';
        $form = $this->forms->form($this->lookups->types[$row->int('submission_id')] ?? 0, $row->nullableInt('monev_id') ?? 0);
        $result = in_array($status, self::RESULTS, true) ? $status : null;
        // Tanpa Form untuk (jenis, monev) ini jawabannya menunjuk kuesioner lain: tetap dikelompokkan supaya dilaporkan.
        $byVersion = $this->builder->group($answers, $row, $result);
        self::reportUnscored($context, $row, $form, $byVersion === [] && !in_array($status, ['', self::NOT_SCORED], true));

        return $byVersion;
    }

    private static function reportUnscored(MigrationContext $context, LegacyRow $row, ?int $form, bool $scoredWithoutSheet): void
    {
        $detail = match (true) {
            $form === null => 'kuesioner monev tidak ada untuk jenis ini, kursi tanpa lembar',
            $scoredWithoutSheet => 'status monev sudah dinilai tanpa jawaban, kursi menunggu',
            default => null,
        };
        $detail === null || $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submission_monevs', $row->id(), $detail));
    }

    /**
     * @return array<int, array{period: ?int, step: ?int, created: CarbonImmutable}> id laporan anak =>
     */
    private static function reports(): array
    {
        $out = [];
        foreach (DB::table('form_submissions')->whereNotNull('parent_submission_id')->get(['id', 'submission_period_id', 'form_phase_detail_id', 'created_at']) as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $out[$row->id()] = [
                'period' => $row->nullableInt('submission_period_id'), 'step' => $row->nullableInt('form_phase_detail_id'),
                'created' => CarbonImmutable::parse($row->nullableString('created_at') ?? 'now'),
            ];
        }

        return $out;
    }

    /**
     * @return list<LegacyRow>
     */
    private static function rows(MigrationContext $context, string $table): array
    {
        $out = [];
        foreach (ArchivedRows::read($context, $table) as $original) {
            if (!RuleSkip::applies($context, self::NAME, $original)) {
                $out[] = $context->rules->apply($original);
            }
        }

        return $out;
    }
}
