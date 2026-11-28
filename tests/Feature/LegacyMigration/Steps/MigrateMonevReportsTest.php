<?php

use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigrateMonevReports;
use App\Models\FormSubmission;
use App\Queries\Monev\MonevCycles;
use App\States\Submission\Approved;
use App\States\Submission\UnderReview;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Baris v1 disisipkan pemanggil lebih dulu; koneksi legacy hanya-baca begitu langkah pertama membacanya.
 */
function monevReportsRun(): object
{
    $context = legacyContext();
    (new MigrateFormsV1)->run($context);
    $structure = FormV1Structure::forType(1);
    $parents = [];
    foreach ([10 => Approved::class, 11 => UnderReview::class, 12 => Approved::class] as $legacy => $status) {
        $parents[$legacy] = FormSubmission::factory()->create([
            'form_id' => $structure->formId, 'form_phase_detail_id' => $structure->submitStepId, 'status' => $status, 'is_submitted' => true, 'legacy_id' => $legacy,
        ]);
        $context->ids->record('submissions', $legacy, 'form_submissions', $parents[$legacy]->id);
    }
    (new MigrateMonevReports)->run($context);

    return (object) ['context' => $context, 'parents' => $parents, 'structure' => $structure];
}

function migMonevReportOf(FormSubmission $parent, int $cycle, object $run): ?object
{
    return DB::table('form_submissions')->where('parent_submission_id', $parent->id)->where('form_phase_detail_id', $run->structure->monev[$cycle]['step'])->first();
}

/** @return array<int, string|null> */
function monevReportAnswers(int $reportId): array
{
    return DB::table('form_field_responses')->where('form_submission_id', $reportId)->orderBy('form_field_id')->pluck('value', 'form_field_id')->all();
}

/** @param array<string, scalar|null> $overrides */
function monevReportFile(int $id, int $type, array $overrides = []): array
{
    return array_merge(['id' => $id, 'submission_id' => 10, 'file_type_id' => $type, 'file_path' => "private/monev/{$id}.pdf", 'created_at' => '2025-01-01 00:00:00'], $overrides);
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture('submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files');
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian']]);
    legacyInsert('submissions', [
        ['id' => 10, 'submission_type_id' => 1, 'created_at' => '2019-03-05 17:30:00'], ['id' => 11, 'submission_type_id' => 1], ['id' => 12, 'submission_type_id' => 1],
    ]);
    legacyInsert('monevs', [['id' => 10, 'nama' => 'Monev 70 Penelitian 2025', 'is_active' => 1], ['id' => 12, 'nama' => 'Monev 100 Penelitian 2025', 'is_active' => 1]]);
    legacyInsert('file_type_formats', [['id' => 1, 'nama' => 'pdf'], ['id' => 2, 'nama' => 'URL']]);
    legacyInsert('file_types', [
        ['id' => 1, 'file_type_format_id' => 1, 'nama' => 'Laporan Kemajuan 70%'], ['id' => 2, 'file_type_format_id' => 1, 'nama' => 'Logbook 100%'],
        ['id' => 3, 'file_type_format_id' => 2, 'nama' => 'Tautan Video'],
    ]);
    foreach ([1, 2, 4, 5, 6] as $id) {
        putLegacy("private/monev/{$id}.pdf", '%PDF-1.4');
    }
});

it('writes a sent report per cycle with its files', function () {
    legacyInsert('submission_additional_files', [
        monevReportFile(1, 1), monevReportFile(2, 2, ['created_at' => '2025-06-01 00:00:00']),
        monevReportFile(3, 3, ['file_path' => null, 'file_url' => ' https://example.test/video ', 'created_at' => '2025-06-02 00:00:00']),
    ]);

    $run = monevReportsRun();

    $first = migMonevReportOf($run->parents[10], 1, $run);
    $second = migMonevReportOf($run->parents[10], 2, $run);
    $fields = $run->structure->monev;
    $audits = DB::table('activity_log')->where('description', MonevCycles::REPORT_SUBMITTED_AUDIT)->orderBy('created_at')->get();
    expect([$first->status, $first->is_submitted, $first->form_id, $first->submitted_by, $first->last_completed_step])
        ->toBe(['submitted', true, $fields[1]['form'], $run->parents[10]->submitted_by, 1])
        ->and($first->submission_period_id)->toBe($run->parents[10]->submission_period_id)
        ->and(monevReportAnswers($first->id))->toBe([$fields[1]['fields'][1] => 'legacy/monev/1.pdf'])
        ->and(monevReportAnswers($second->id))->toBe([$fields[2]['fields'][2] => 'legacy/monev/2.pdf', $fields[2]['fields'][3] => 'https://example.test/video'])
        ->and(json_decode((string) $second->submitted_field_labels, true))->toEqual($fields[2]['labels'])
        ->and($audits->pluck('subject_id')->all())->toBe([$first->id, $second->id])
        ->and($audits->pluck('created_at')->all())->toBe(['2025-01-01 08:00:00', '2025-06-02 08:00:00'])
        ->and($run->context->ids->require('submission_additional_files', 3, 'form_field_responses'))->not->toBeNull();
});

it('reads the report date the cycle board shows', function () {
    legacyInsert('submission_additional_files', [monevReportFile(1, 1, ['created_at' => '2025-01-01 00:00:00']), monevReportFile(2, 2)]);

    $run = monevReportsRun();

    expect(MonevCycles::run($run->parents[10]->refresh())[0]->submittedAt)->toBe('2025-01-01T08:00:00+08:00');
});

it('writes a draft report for a cycle with a reviewer but no files', function () {
    legacyInsert('submission_monevs', [['id' => 3, 'submission_id' => 12, 'monev_id' => 12, 'reviewer_id' => 1, 'created_at' => '2025-07-01 00:00:00']]);

    $run = monevReportsRun();

    $report = migMonevReportOf($run->parents[12], 1, $run);
    expect([$report->status, $report->is_submitted, $report->submitted_field_labels])->toBe(['draft', false, null])
        ->and($report->cycle_opened_at)->toStartWith('2025-07-01 08:00:00')
        ->and(DB::table('activity_log')->where('subject_id', $report->id)->count())->toBe(0)
        ->and($run->context->ids->require('submission_monevs', 3, 'form_submissions'))->toBe($report->id);
});

it('keeps the newest file per field and reports the rest', function () {
    legacyInsert('submission_additional_files', [monevReportFile(4, 1), monevReportFile(5, 1, ['created_at' => '2025-02-01 00:00:00'])]);

    $run = monevReportsRun();

    expect(monevReportAnswers(migMonevReportOf($run->parents[10], 1, $run)->id))->toBe([$run->structure->monev[1]['fields'][1] => 'legacy/monev/5.pdf'])
        ->and(ids($run->context->report, FindingCode::DuplicateRow))->toBe([4])
        ->and(Storage::disk('local')->exists('legacy/monev/4.pdf'))->toBeFalse();
});

it('stores URL file types as links and reports other text', function () {
    legacyInsert('submission_additional_files', [
        monevReportFile(1, 1), monevReportFile(3, 3, ['file_path' => null, 'file_url' => 'bukan tautan']),
        monevReportFile(6, 2, ['file_path' => null, 'file_url' => null]),
    ]);

    $run = monevReportsRun();

    expect(ids($run->context->report, FindingCode::InvalidValue))->toBe([3, 6])
        ->and($run->context->ids->find('submission_additional_files', 3, 'form_field_responses'))->toBeNull();
});

it('refuses monev on a submission that was not approved', function () {
    legacyInsert('submission_additional_files', [monevReportFile(6, 1, ['submission_id' => 11])]);
    legacyInsert('submission_monevs', [['id' => 7, 'submission_id' => 11, 'monev_id' => 10, 'reviewer_id' => 1]]);

    $run = monevReportsRun();

    expect(DB::table('form_submissions')->where('parent_submission_id', $run->parents[11]->id)->count())->toBe(0)
        ->and(ids($run->context->report, FindingCode::InvalidValue))->toBe([6, 7]);
});

it('reports a file whose type has no cycle', function () {
    legacyInsert('submission_additional_files', [monevReportFile(1, 1), monevReportFile(8, 99)]);

    $run = monevReportsRun();

    expect(ids($run->context->report, FindingCode::OrphanReference))->toBe([8]);
});

it('archives the file table once and counts rows', function () {
    legacyInsert('submission_additional_files', [monevReportFile(1, 1)]);

    $run = monevReportsRun();

    expect(DB::table('legacy_records')->where('source_table', 'submission_additional_files')->count())->toBe(1)
        ->and($run->context->report->toJson())->toContain('"laporan-monev"')->toContain('"form_field_responses"');
});
