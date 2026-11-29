<?php

use App\Enums\MonevCycleState;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigrateMonevEvaluations;
use App\LegacyMigration\Steps\MigrateMonevReports;
use App\LegacyMigration\Steps\MigrateMonevScores;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\ReviewFormFieldResponse;
use App\Models\User;
use App\Queries\Monev\MonevCycles;
use App\Queries\Review\VisibleReviewerScores;
use App\States\Submission\Approved;
use App\Support\Review\FieldResponseFormatter;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Baris v1 disisipkan pemanggil lebih dulu; koneksi legacy hanya-baca begitu langkah pertama membacanya.
 */
function monevScoresRun(): object
{
    $context = legacyContext();
    (new MigrateFormsV1)->run($context);
    $structure = FormV1Structure::forType(1);
    $parent = FormSubmission::factory()->create([
        'form_id' => $structure->formId, 'form_phase_detail_id' => $structure->submitStepId, 'status' => Approved::class, 'is_submitted' => true, 'legacy_id' => 10,
    ]);
    $context->ids->record('submissions', 10, 'form_submissions', $parent->id);
    foreach ([1, 2, 3, 4] as $legacy) {
        $context->ids->record('reviewers', $legacy, 'reviewers', Reviewer::factory()->create()->id);
    }
    (new MigrateMonevEvaluations)->run($context);
    (new MigrateMonevReports)->run($context);
    (new MigrateMonevScores)->run($context);

    return (object) ['context' => $context, 'parent' => $parent, 'structure' => $structure];
}

function monevScoresSeat(int $monevRow): object
{
    return DB::table('submission_reviewers')->where('id', app(IdMap::class)->require('submission_monevs', $monevRow, 'submission_reviewers'))->sole();
}

/** @return list<object> */
function monevScoresSheets(int $seatId): array
{
    return DB::table('review_form_responses')->join('reviewer_form_assignments', 'reviewer_form_assignments.id', '=', 'review_form_responses.reviewer_form_assignment_id')
        ->where('submission_reviewer_id', $seatId)->orderBy('review_form_responses.id')->get(['review_form_responses.*'])->all();
}

/** @return array<string, string|null> */
function monevScoresAnswers(int $responseId): array
{
    return DB::table('review_form_field_responses')->join('review_form_fields', 'review_form_fields.id', '=', 'review_form_field_responses.review_form_field_id')
        ->where('review_form_response_id', $responseId)->orderBy('review_form_fields.order')->pluck('review_form_field_responses.value', 'review_form_fields.label')->all();
}

/** @return list<int> */
function monevScoresIds(MigrationReport $report, FindingCode $code, string $table): array
{
    $found = array_filter($report->findingsOf($code), static fn ($finding): bool => $finding->sourceTable === $table);

    return array_values(array_map(static fn ($finding): int => (int) $finding->sourceId, $found));
}

/** @param array<string, scalar|null> $overrides */
function monevScoresRow(int $id, int $monev, int $reviewer, int $status, array $overrides = []): array
{
    return array_merge(['id' => $id, 'submission_id' => 10, 'monev_id' => $monev, 'reviewer_id' => $reviewer, 'submission_monev_status_id' => $status,
        'created_at' => '2025-09-20 00:00:00', 'updated_at' => '2025-10-01 00:00:00'], $overrides);
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture(
        'submission_types', 'submissions', 'monevs', 'submission_monevs', 'submission_monev_statuses', 'file_type_formats', 'file_types', 'submission_additional_files',
        'questionnaire_forms', 'questions', 'question_types', 'choices', 'answers',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian']]);
    legacyInsert('submissions', [['id' => 10, 'submission_type_id' => 1, 'created_at' => '2019-03-05 17:30:00'], ['id' => 11, 'submission_type_id' => 1]]);
    legacyInsert('monevs', [['id' => 10, 'nama' => 'Monev 70 Penelitian 2025', 'is_active' => 1], ['id' => 12, 'nama' => 'Monev 100 Penelitian 2025', 'is_active' => 1]]);
    legacyInsert('submission_monev_statuses', [
        ['id' => 1, 'nama' => 'Lolos'], ['id' => 2, 'nama' => 'Tidak Lolos'], ['id' => 3, 'nama' => 'Belum Dimonev'], ['id' => 4, 'nama' => 'Sudah Dimonev'],
    ]);
    legacyInsert('file_type_formats', [['id' => 1, 'nama' => 'pdf']]);
    legacyInsert('file_types', [['id' => 1, 'file_type_format_id' => 1, 'nama' => 'Laporan 70%'], ['id' => 2, 'file_type_format_id' => 1, 'nama' => 'Laporan 100%']]);
    legacyInsert('submission_additional_files', [
        ['id' => 1, 'submission_id' => 10, 'file_type_id' => 1, 'file_path' => 'private/monev/1.pdf', 'created_at' => '2025-09-20 00:00:00'],
        ['id' => 9, 'submission_id' => 11, 'file_type_id' => 2, 'created_at' => '2025-09-20 00:00:00'],
    ]);
    putLegacy('private/monev/1.pdf', '%PDF-1.4');
    legacyInsert('question_types', [['id' => 1, 'nama' => 'Text'], ['id' => 2, 'nama' => 'Radio'], ['id' => 3, 'nama' => 'Checkbox']]);
    legacyInsert('questionnaire_forms', [
        ['id' => 18, 'submission_type_id' => 1, 'monev_id' => 10, 'version' => 1, 'created_at' => '2025-09-01 00:00:00'],
        ['id' => 19, 'submission_type_id' => 1, 'monev_id' => 10, 'version' => 2, 'parent_id' => 18, 'created_at' => '2025-09-10 00:00:00'],
        ['id' => 29, 'submission_type_id' => 1, 'monev_id' => 12, 'version' => 1, 'created_at' => '2025-12-01 00:00:00'],
    ]);
    legacyInsert('questions', [
        ['id' => 1, 'questionnaire_form_id' => 18, 'question_type_id' => 1, 'pertanyaan' => 'Lama', 'is_required' => 1],
        ['id' => 2, 'questionnaire_form_id' => 19, 'question_type_id' => 1, 'pertanyaan' => 'Kesesuaian', 'is_required' => 1],
        ['id' => 3, 'questionnaire_form_id' => 19, 'question_type_id' => 2, 'pertanyaan' => 'Kemajuan', 'is_required' => 1],
        ['id' => 4, 'questionnaire_form_id' => 19, 'question_type_id' => 3, 'pertanyaan' => 'Dokumen', 'is_required' => 0],
        ['id' => 5, 'questionnaire_form_id' => 29, 'question_type_id' => 1, 'pertanyaan' => 'Akhir', 'is_required' => 1],
    ]);
    legacyInsert('choices', [
        ['id' => 1, 'question_id' => 3, 'keterangan' => 'Sesuai'], ['id' => 2, 'question_id' => 3, 'keterangan' => 'Tidak sesuai'],
        ['id' => 3, 'question_id' => 4, 'keterangan' => 'Laporan kemajuan, final'], ['id' => 4, 'question_id' => 4, 'keterangan' => 'Log book'],
    ]);
});

it('scores a monev report with the v1 answers and the result', function () {
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1)]);
    legacyInsert('answers', [
        ['id' => 1, 'question_id' => 2, 'submission_monev_id' => 1, 'jawaban' => 'Baik', 'created_at' => '2025-09-21 00:00:00', 'updated_at' => '2025-09-21 00:00:00'],
        ['id' => 2, 'question_id' => 3, 'submission_monev_id' => 1, 'jawaban' => ' Sesuai ', 'created_at' => '2025-09-21 00:00:00', 'updated_at' => '2025-09-22 00:00:00'],
        ['id' => 3, 'question_id' => 4, 'submission_monev_id' => 1, 'jawaban' => 'Log book;Laporan kemajuan, final', 'created_at' => '2025-09-21 00:00:00'],
    ]);

    monevScoresRun();

    $seat = monevScoresSeat(1);
    $sheets = monevScoresSheets($seat->id);
    expect([$seat->status, $seat->evaluation_status])->toBe(['active', 'completed'])
        ->and($sheets)->toHaveCount(1)
        ->and([$sheets[0]->status, $sheets[0]->submitted_at])->toBe(['submitted', '2025-09-22 08:00:00'])
        ->and($sheets[0]->review_evaluation_form_version_id)->toBe(app(IdMap::class)->require('questionnaire_forms', 19, 'review_evaluation_form_versions'))
        ->and(monevScoresAnswers($sheets[0]->id))->toBe([
            'Kesesuaian' => 'Baik', 'Kemajuan' => 'Sesuai', 'Dokumen' => '["Laporan kemajuan, final","Log book"]', 'Hasil Monev (v1)' => 'Lolos',
        ]);
});

it('[BR-MON-09] shows the migrated monev score to the researcher', function () {
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1)]);
    legacyInsert('answers', [['id' => 1, 'question_id' => 2, 'submission_monev_id' => 1, 'jawaban' => 'Baik', 'created_at' => '2025-09-21 00:00:00']]);

    $run = monevScoresRun();

    $report = FormSubmission::findOrFail(monevScoresSeat(1)->form_submission_id);
    expect(VisibleReviewerScores::run(User::findOrFail($run->parent->submitted_by), $report)['visible'])->toBeTrue();
});

it('shows a checkbox choice containing a comma as one choice', function () {
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1)]);
    legacyInsert('answers', [
        ['id' => 3, 'question_id' => 4, 'submission_monev_id' => 1, 'jawaban' => 'Laporan kemajuan, final;Log book', 'created_at' => '2025-09-21 00:00:00'],
    ]);

    monevScoresRun();

    $field = app(IdMap::class)->require('questions', 4, 'review_form_fields');
    $response = ReviewFormFieldResponse::query()->where('review_form_field_id', $field)->sole();
    expect(FieldResponseFormatter::readable($response))->toBe('Laporan kemajuan, final, Log book')
        ->and(json_decode((string) $response->value, true))->toBe(['Laporan kemajuan, final', 'Log book']);
});

it('keeps answers on an older questionnaire as superseded history', function () {
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1)]);
    legacyInsert('answers', [
        ['id' => 1, 'question_id' => 1, 'submission_monev_id' => 1, 'jawaban' => 'Lama', 'created_at' => '2025-09-05 00:00:00'],
        ['id' => 2, 'question_id' => 2, 'submission_monev_id' => 1, 'jawaban' => 'Baru', 'created_at' => '2025-09-21 00:00:00'],
    ]);

    monevScoresRun();

    $sheets = monevScoresSheets(monevScoresSeat(1)->id);
    expect($sheets)->toHaveCount(2)
        ->and($sheets[0]->superseded_at)->toBe('2025-09-21 08:00:00')
        ->and(monevScoresAnswers($sheets[0]->id))->toBe(['Lama' => 'Lama'])
        ->and(monevScoresAnswers($sheets[1]->id))->toBe(['Kesesuaian' => 'Baru', 'Hasil Monev (v1)' => 'Lolos']);
});

it('writes a result-only sheet when v1 has a result but no answers', function () {
    legacyInsert('submission_monevs', [monevScoresRow(2, 12, 2, 2)]);

    monevScoresRun();

    $sheets = monevScoresSheets(monevScoresSeat(2)->id);
    expect($sheets)->toHaveCount(1)
        ->and($sheets[0]->review_evaluation_form_version_id)->toBe(app(IdMap::class)->require('questionnaire_forms', 29, 'review_evaluation_form_versions'))
        ->and($sheets[0]->submitted_at)->toBe('2025-10-01 08:00:00')
        ->and(monevScoresAnswers($sheets[0]->id))->toBe(['Hasil Monev (v1)' => 'Tidak Lolos'])
        ->and(monevScoresSeat(2)->evaluation_status)->toBe('completed');
});

it('leaves a seat pending for a report not yet scored', function () {
    legacyInsert('submission_monevs', [monevScoresRow(3, 12, 3, 3), monevScoresRow(4, 12, 4, 4)]);

    $run = monevScoresRun();

    expect([monevScoresSeat(3)->evaluation_status, monevScoresSeat(4)->evaluation_status])->toBe(['pending', 'pending'])
        ->and(DB::table('reviewer_form_assignments')->count())->toBe(0)
        ->and(monevScoresIds($run->context->report, FindingCode::InvalidValue, 'submission_monevs'))->toBe([4]);
});

it('[BR-MON-02] opens Monev II after a scored Monev I in an active period', function () {
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1)]);
    legacyInsert('answers', [['id' => 1, 'question_id' => 2, 'submission_monev_id' => 1, 'jawaban' => 'Baik', 'created_at' => '2025-09-21 00:00:00']]);

    $run = monevScoresRun();
    DB::table('submission_dates')->insert([
        'submission_period_id' => $run->parent->submission_period_id, 'type' => 'submit', 'cycle' => 2, 'datetime' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $cycles = MonevCycles::run($run->parent->refresh());
    expect($cycles[0]->state)->toBe(MonevCycleState::Done)
        ->and($cycles[1]->state)->toBe(MonevCycleState::Open);
});

it('reports answers filed under another type\'s questionnaire', function () {
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1)]);
    legacyInsert('answers', [
        ['id' => 1, 'question_id' => 2, 'submission_monev_id' => 1, 'jawaban' => 'Baik', 'created_at' => '2025-09-21 00:00:00'],
        ['id' => 5, 'question_id' => 5, 'submission_monev_id' => 1, 'jawaban' => 'Lain', 'created_at' => '2025-09-21 00:00:00'],
    ]);

    $run = monevScoresRun();

    expect(monevScoresIds($run->context->report, FindingCode::InvalidValue, 'answers'))->toBe([5])
        ->and(DB::table('review_form_field_responses')->where('value', 'Lain')->count())->toBe(0);
});

it('reports the answers of a row whose type has no questionnaire for its monev', function () {
    legacyInsert('monevs', [['id' => 14, 'nama' => 'Monev 70 Lain', 'is_active' => 1]]);
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1), monevScoresRow(5, 14, 2, 1)]);
    legacyInsert('answers', [
        ['id' => 1, 'question_id' => 2, 'submission_monev_id' => 1, 'jawaban' => 'Baik', 'created_at' => '2025-09-21 00:00:00'],
        ['id' => 6, 'question_id' => 2, 'submission_monev_id' => 5, 'jawaban' => 'Lain', 'created_at' => '2025-09-21 00:00:00'],
    ]);

    $run = monevScoresRun();

    expect(monevScoresIds($run->context->report, FindingCode::InvalidValue, 'answers'))->toBe([6])
        ->and(monevScoresIds($run->context->report, FindingCode::InvalidValue, 'submission_monevs'))->toBe([5]);
});

it('archives its source tables once and counts rows', function () {
    legacyInsert('submission_monevs', [monevScoresRow(1, 10, 1, 1)]);
    legacyInsert('answers', [['id' => 1, 'question_id' => 2, 'submission_monev_id' => 1, 'jawaban' => 'Baik', 'created_at' => '2025-09-21 00:00:00']]);

    $run = monevScoresRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('submission_monevs'), $count('submission_monev_statuses'), $count('answers')])->toBe([1, 4, 1])
        ->and($run->context->report->toJson())->toContain('"penilaian-monev"')->toContain('"submission_reviewers"');
});
