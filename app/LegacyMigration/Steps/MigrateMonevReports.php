<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\FormsV1\FormV1;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Monev\MonevReportAudit;
use App\LegacyMigration\Monev\ReportAnswers;
use App\LegacyMigration\Monev\ReportCycle;
use App\LegacyMigration\Monev\ReportCycles;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Reviews\ParentSubmissions;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use App\States\Submission\Draft;
use App\States\Submission\Submitted;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Satu laporan monev anak per (pengajuan, siklus) yang punya baris monev atau file v1 (keputusan builder 11): terkirim
 * bila punya isian, dengan entri audit kirim pada file terakhirnya (B30 d), selain itu draf. Isiannya file tambahan v1.
 */
final class MigrateMonevReports implements Step
{
    public const NAME = 'laporan-monev';

    /** @var array<int, FormV1> */
    private array $forms = [];

    private int $answers = 0;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        $parents = ParentSubmissions::load();
        $cycles = ReportCycles::read($context, $submissions);
        $parentIds = [];
        foreach ($cycles as $cycle) {
            $parent = $submissions->find($cycle->v1SubmissionId);
            $row = $parent === null ? null : $parents->find($parent);
            if ($parent !== null && $row !== null) {
                $this->write($context, $cycle, $parent, $row);
                $parentIds[$parent] = true;
            }
        }

        $context->report->count(new RowCount(self::NAME, 'submission_additional_files', $context->source->count('submission_additional_files'), 'form_field_responses', $this->answers));
        $context->report->count(new RowCount(self::NAME, 'submissions', count($parentIds), 'form_submissions', count($cycles)));
    }

    /**
     * @param  array{period: ?int, user: int, created: CarbonImmutable}  $parent
     */
    private function write(MigrationContext $context, ReportCycle $cycle, int $parentId, array $parent): void
    {
        $form = $this->forms[$cycle->typeId] ??= FormV1Structure::forType($cycle->typeId);
        $answers = ReportAnswers::of($cycle, $form, $context);
        $times = array_filter(array_map(static fn ($row): ?CarbonImmutable => $row->utcDateTime('created_at'), [...$cycle->monevRows, ...$cycle->files]));
        [$first, $last] = $times === [] ? [$parent['created'], $parent['created']] : [min($times), max($times)];
        $sent = $answers !== [];
        $report = DB::table('form_submissions')->insertGetId([
            'form_id' => $form->monev[$cycle->cycle]['form'], 'form_phase_detail_id' => $form->monev[$cycle->cycle]['step'], 'parent_submission_id' => $parentId,
            'submitted_by' => $parent['user'], 'submission_period_id' => $parent['period'], 'status' => $sent ? Submitted::$name : Draft::$name,
            'is_submitted' => $sent, 'last_completed_step' => 1, 'cycle_opened_at' => $first,
            'submitted_field_labels' => $sent ? json_encode($form->monev[$cycle->cycle]['labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            'created_at' => $first, 'updated_at' => $last,
        ]);
        $mapped = [];
        foreach ($answers as $field => $answer) {
            $mapped[$answer['file']] = DB::table('form_field_responses')->insertGetId([
                'form_submission_id' => $report, 'form_field_id' => $field, 'value' => $answer['value'], 'created_at' => $answer['at'], 'updated_at' => $answer['at'],
            ]);
        }
        $context->ids->recordMany('submission_additional_files', 'form_field_responses', $mapped);
        $context->ids->recordMany('submission_monevs', 'form_submissions', array_fill_keys(array_map(static fn ($row): int => $row->id(), $cycle->monevRows), $report));
        $this->answers += count($mapped);
        if ($sent) {
            $at = max(array_column($answers, 'at'));
            DB::table('activity_log')->insert(MonevReportAudit::row($report, $parent['user'], $cycle->v1SubmissionId, $at));
        }
    }
}
