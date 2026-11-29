<?php

use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigrateProposalEvaluations;
use App\LegacyMigration\Steps\MigrateReviews;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\SubmissionPeriod;
use App\Models\User;
use App\Queries\Review\VisibleReviewerScores;
use App\States\Submission\Approved;
use App\States\Submission\UnderReview;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Langkah sebelumnya, pengajuan dan reviewer v2, lalu langkah review. Koneksi legacy menjadi hanya-baca begitu langkah
 * pertama membacanya, jadi semua baris v1 harus sudah disisipkan sebelum fungsi ini dipanggil.
 */
function reviewsRun(): object
{
    $context = legacyContext();
    (new MigrateFormsV1)->run($context);
    (new MigrateProposalEvaluations)->run($context);
    $period = SubmissionPeriod::factory()->create()->id;
    $run = (object) [
        'context' => $context, 'period' => $period,
        'approved' => reviewsSubmission(10, Approved::class, $period), 'waiting' => reviewsSubmission(11, UnderReview::class, $period),
        'other' => reviewsSubmission(12, Approved::class, $period), 'alice' => Reviewer::factory()->create(), 'bob' => Reviewer::factory()->create(),
    ];
    $context->ids->record('reviewers', 1, 'reviewers', $run->alice->id);
    $context->ids->record('reviewers', 2, 'reviewers', $run->bob->id);
    $context->ids->record('reviewers', 3, 'reviewers', $run->alice->id);
    (new MigrateReviews)->run($context);

    return $run;
}

function reviewsSubmission(int $legacyId, string $status, int $period): FormSubmission
{
    $structure = FormV1Structure::forType(1);
    $submission = FormSubmission::factory()->create([
        'form_id' => $structure->formId, 'form_phase_detail_id' => $structure->submitStepId, 'status' => $status,
        'is_submitted' => true, 'legacy_id' => $legacyId, 'submission_period_id' => $period,
    ]);
    app(IdMap::class)->record('submissions', $legacyId, 'form_submissions', $submission->id);

    return $submission;
}

function reviewsSeat(int $rsrId): object
{
    return DB::table('submission_reviewers')->where('id', app(IdMap::class)->require('reviewer_submission_revisions', $rsrId, 'submission_reviewers'))->sole();
}

/** @return list<object> */
function reviewsSheets(int $seatId): array
{
    return DB::table('review_form_responses')->join('reviewer_form_assignments', 'reviewer_form_assignments.id', '=', 'review_form_responses.reviewer_form_assignment_id')
        ->where('reviewer_form_assignments.submission_reviewer_id', $seatId)->orderBy('review_form_responses.id')
        ->get(['review_form_responses.*'])->all();
}

/** @return array<string, string|null> */
function reviewsAnswers(int $responseId): array
{
    return DB::table('review_form_field_responses')->join('review_form_fields', 'review_form_fields.id', '=', 'review_form_field_responses.review_form_field_id')
        ->where('review_form_response_id', $responseId)->orderBy('review_form_fields.order')->pluck('review_form_field_responses.value', 'review_form_fields.label')->all();
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture(
        'submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files', 'schemes',
        'evaluation_components', 'evaluation_component_statuses', 'evaluation_indicators', 'evaluation_indicator_statuses', 'scale_definitions', 'scale_definition_statuses',
        'reviewer_submission_revisions', 'submission_evaluations',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian']]);
    legacyInsert('submissions', [
        ['id' => 10, 'submission_type_id' => 1, 'created_at' => '2019-03-05 17:30:00'], ['id' => 11, 'submission_type_id' => 1], ['id' => 12, 'submission_type_id' => 1],
    ]);
    foreach (['evaluation_component_statuses', 'evaluation_indicator_statuses', 'scale_definition_statuses'] as $table) {
        legacyInsert($table, [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Tidak Aktif']]);
    }
    legacyInsert('evaluation_components', [
        ['id' => 2, 'submission_type_id' => 1, 'evaluation_component_status_id' => 2, 'nama' => 'Lama'],
        ['id' => 28, 'submission_type_id' => 1, 'evaluation_component_status_id' => 1, 'nama' => 'Baru'],
    ]);
    legacyInsert('evaluation_indicators', [
        ['id' => 2, 'evaluation_component_id' => 2, 'evaluation_indicator_status_id' => 2, 'nama' => 'Rumusan'],
        ['id' => 28, 'evaluation_component_id' => 28, 'evaluation_indicator_status_id' => 1, 'nama' => 'Kebaruan'],
        ['id' => 29, 'evaluation_component_id' => 28, 'evaluation_indicator_status_id' => 1, 'nama' => 'Metode'],
    ]);
    legacyInsert('scale_definitions', [
        ['id' => 100, 'evaluation_indicator_id' => 28, 'scale_definition_status_id' => 1, 'nama_skala' => 'A', 'nilai_skala' => '6'],
        ['id' => 101, 'evaluation_indicator_id' => 28, 'scale_definition_status_id' => 1, 'nama_skala' => 'B', 'nilai_skala' => '4'],
        ['id' => 110, 'evaluation_indicator_id' => 2, 'scale_definition_status_id' => 1, 'nama_skala' => 'C', 'nilai_skala' => '5'],
        ['id' => 120, 'evaluation_indicator_id' => 29, 'scale_definition_status_id' => 1, 'nama_skala' => 'D', 'nilai_skala' => '1'],
    ]);
});

it('writes one active seat per submission and reviewer with its scores', function () {
    legacyInsert('reviewer_submission_revisions', [
        ['id' => 1, 'submission_id' => 10, 'reviewer_id' => 1, 'created_at' => '2024-02-01 00:00:00', 'updated_at' => '2024-02-01 00:00:00'],
        ['id' => 2, 'submission_id' => 10, 'reviewer_id' => 2, 'created_at' => '2024-02-01 00:00:00'],
    ]);
    legacyInsert('submission_evaluations', [
        ['id' => 1, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 1, 'created_at' => '2024-02-02 01:00:00'],
        ['id' => 2, 'scale_definition_id' => 120, 'reviewer_submission_revision_id' => 1, 'created_at' => '2024-02-02 02:00:00'],
    ]);

    $r = reviewsRun();

    $scored = reviewsSeat(1);
    $sheets = reviewsSheets($scored->id);
    $assignment = DB::table('reviewer_form_assignments')->where('submission_reviewer_id', $scored->id)->sole();
    expect([$scored->status, $scored->evaluation_status, $scored->reviewer_id, $scored->form_submission_id])->toBe(['active', 'completed', $r->alice->id, $r->approved->id])
        ->and($scored->created_at)->toBe('2024-02-01 08:00:00')
        ->and([reviewsSeat(2)->status, reviewsSeat(2)->evaluation_status])->toBe(['active', 'not_required'])
        ->and(DB::table('reviewer_form_assignments')->where('submission_reviewer_id', reviewsSeat(2)->id)->count())->toBe(0)
        ->and([$assignment->is_required, $assignment->is_active, $assignment->due_date])->toBe([true, true, null])
        ->and($assignment->review_evaluation_form_id)->toBe(app(IdMap::class)->require('submission_types', 1, 'review_evaluation_forms'))
        ->and($sheets)->toHaveCount(1)
        ->and([$sheets[0]->status, $sheets[0]->submitted_at, $sheets[0]->superseded_at, $sheets[0]->final_notes])->toBe(['submitted', '2024-02-02 10:00:00', null, null])
        ->and($sheets[0]->review_evaluation_form_version_id)->toBe(app(IdMap::class)->require('evaluation_components', 28, 'review_evaluation_form_versions'))
        ->and(reviewsAnswers($sheets[0]->id))->toBe(['Kebaruan' => '6', 'Metode' => '1']);
});

it('keeps a seat without scores pending while the submission awaits a decision', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 3, 'submission_id' => 11, 'reviewer_id' => 2]]);

    $r = reviewsRun();

    expect(reviewsSeat(3)->evaluation_status)->toBe('pending');
});

it('merges seats of the same person, keeping the most recently scored one', function () {
    legacyInsert('reviewer_submission_revisions', [
        ['id' => 4, 'submission_id' => 12, 'reviewer_id' => 1, 'created_at' => '2024-01-01 00:00:00'],
        ['id' => 5, 'submission_id' => 12, 'reviewer_id' => 3, 'created_at' => '2025-01-01 00:00:00'],
    ]);
    legacyInsert('submission_evaluations', [
        ['id' => 1, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 4, 'created_at' => '2024-02-02 01:00:00'],
        ['id' => 2, 'scale_definition_id' => 101, 'reviewer_submission_revision_id' => 5, 'created_at' => '2025-02-02 01:00:00'],
    ]);

    $r = reviewsRun();
    $context = $r->context;

    $seat = reviewsSeat(5);
    expect(DB::table('submission_reviewers')->where('form_submission_id', $r->other->id)->count())->toBe(1)
        ->and(reviewsSeat(4)->id)->toBe($seat->id)
        ->and($seat->created_at)->toBe('2025-01-01 08:00:00')
        ->and(reviewsAnswers(reviewsSheets($seat->id)[0]->id))->toBe(['Kebaruan' => '4'])
        ->and(ids($context->report, FindingCode::DuplicateRow))->toBe([4]);
});

it('takes the last scale when an indicator was scored twice', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 6, 'submission_id' => 12, 'reviewer_id' => 2]]);
    legacyInsert('submission_evaluations', [
        ['id' => 20, 'scale_definition_id' => 101, 'reviewer_submission_revision_id' => 6, 'created_at' => '2024-02-02 01:00:00'],
        ['id' => 21, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 6, 'created_at' => '2024-02-02 01:00:00'],
    ]);

    $r = reviewsRun();
    $context = $r->context;

    expect(reviewsAnswers(reviewsSheets(reviewsSeat(6)->id)[0]->id))->toBe(['Kebaruan' => '6'])
        ->and(ids($context->report, FindingCode::DuplicateRow))->toBe([20]);
});

it('keeps a sheet on an older version as superseded history', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 7, 'submission_id' => 12, 'reviewer_id' => 2]]);
    legacyInsert('submission_evaluations', [
        ['id' => 30, 'scale_definition_id' => 110, 'reviewer_submission_revision_id' => 7, 'created_at' => '2025-01-01 00:00:00'],
        ['id' => 31, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 7, 'created_at' => '2026-03-10 00:00:00'],
    ]);

    $r = reviewsRun();

    $sheets = reviewsSheets(reviewsSeat(7)->id);
    expect($sheets)->toHaveCount(2)
        ->and($sheets[0]->superseded_at)->toBe('2026-03-10 08:00:00')
        ->and($sheets[1]->superseded_at)->toBeNull()
        ->and(DB::table('reviewer_form_assignments')->where('submission_reviewer_id', reviewsSeat(7)->id)->count())->toBe(1);
});

it('pins the cohort to the highest scored version at the first sheet', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 1, 'submission_id' => 10, 'reviewer_id' => 1], ['id' => 2, 'submission_id' => 12, 'reviewer_id' => 2]]);
    legacyInsert('submission_evaluations', [
        ['id' => 1, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 1, 'created_at' => '2026-03-10 00:00:00'],
        ['id' => 2, 'scale_definition_id' => 110, 'reviewer_submission_revision_id' => 2, 'created_at' => '2023-01-01 00:00:00'],
    ]);

    $r = reviewsRun();

    $pin = DB::table('evaluation_form_pins')->sole();
    expect([$pin->submission_period_id, $pin->form_phase_detail_id, $pin->review_evaluation_form_id])
        ->toBe([$r->period, FormV1Structure::forType(1)->submitStepId, app(IdMap::class)->require('submission_types', 1, 'review_evaluation_forms')])
        ->and($pin->review_evaluation_form_version_id)->toBe(app(IdMap::class)->require('evaluation_components', 28, 'review_evaluation_form_versions'))
        ->and($pin->pinned_at)->toBe('2023-01-01 08:00:00');
});

it('[BR-REV-12] hides migrated scores from the researcher until the submission is decided', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 1, 'submission_id' => 10, 'reviewer_id' => 1], ['id' => 3, 'submission_id' => 11, 'reviewer_id' => 1]]);
    legacyInsert('submission_evaluations', [
        ['id' => 1, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 1, 'created_at' => '2024-02-02 01:00:00'],
        ['id' => 2, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 3, 'created_at' => '2024-02-02 01:00:00'],
    ]);

    $r = reviewsRun();

    $decided = VisibleReviewerScores::run(User::findOrFail($r->approved->submitted_by), $r->approved);
    expect(VisibleReviewerScores::run(User::findOrFail($r->waiting->submitted_by), $r->waiting)['visible'])->toBeFalse()
        ->and($decided['visible'])->toBeTrue()
        ->and($decided['scores'][0]['answers'] ?? [])->toBe([['label' => 'Kebaruan', 'value' => '6']]);
});

it('reports seats of unmigrated submissions or reviewers', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 8, 'submission_id' => 99, 'reviewer_id' => 1], ['id' => 9, 'submission_id' => 10, 'reviewer_id' => 77]]);

    $r = reviewsRun();
    $context = $r->context;

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([8, 9])
        ->and(DB::table('submission_reviewers')->count())->toBe(0);
});

it('archives its source tables once and counts rows', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 1, 'submission_id' => 10, 'reviewer_id' => 1]]);
    legacyInsert('submission_evaluations', [['id' => 1, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 1, 'created_at' => '2024-02-02 01:00:00']]);

    $r = reviewsRun();
    $context = $r->context;

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('reviewer_submission_revisions'), $count('submission_evaluations')])->toBe([1, 1])
        ->and($context->report->toJson())->toContain('"submission_reviewers"')->toContain('"review_form_field_responses"');
});
