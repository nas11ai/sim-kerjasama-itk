<?php

use App\Actions\Review\FinishReviewRound;
use App\Actions\Review\ResolveReviewSummary;
use App\Actions\Review\StartEvaluationForm;
use App\Actions\Review\SubmitEvaluationAnswers;
use App\Data\Request\EvaluationAnswersInput;
use App\LegacyMigration\Evaluations\EvaluationField;
use App\LegacyMigration\Evaluations\EvaluationFormWriter;
use App\LegacyMigration\Evaluations\EvaluationLink;
use App\LegacyMigration\Evaluations\EvaluationOption;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigrateReviewRounds;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\ReviewEvaluationForm;
use App\Models\ReviewSummary;
use App\Models\SubmissionReviewer;
use App\Queries\Review\DecisionReadiness;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

function roundsRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateReviewRounds)->run($context);

    return $context;
}

function roundsSubmission(string $status, int $legacyId): FormSubmission
{
    $structure = FormV1Structure::forType(1);

    return FormSubmission::factory()->create([
        'form_id' => $structure->formId, 'form_phase_detail_id' => $structure->submitStepId, 'status' => $status, 'is_submitted' => true,
        'legacy_id' => $legacyId, 'created_at' => '2024-01-01 08:00:00', 'updated_at' => '2024-06-01 08:00:00',
    ]);
}

function roundsSeat(FormSubmission $submission, string $evaluation, string $created = '2024-01-02 08:00:00'): SubmissionReviewer
{
    $id = DB::table('submission_reviewers')->insertGetId([
        'form_submission_id' => $submission->id, 'reviewer_id' => Reviewer::factory()->create()->id, 'evaluation_status' => $evaluation,
        'status' => 'active', 'created_at' => $created, 'updated_at' => $created,
    ]);

    return SubmissionReviewer::findOrFail($id);
}

function roundsSheet(SubmissionReviewer $seat, string $submittedAt): void
{
    $form = test()->evaluationForm;
    $assignment = DB::table('reviewer_form_assignments')->insertGetId([
        'submission_reviewer_id' => $seat->id, 'review_evaluation_form_id' => $form['form'], 'is_required' => true, 'assigned_at' => $submittedAt, 'is_active' => true,
    ]);
    $response = DB::table('review_form_responses')->insertGetId([
        'reviewer_form_assignment_id' => $assignment, 'review_evaluation_form_version_id' => $form['version'], 'status' => 'submitted',
        'submitted_at' => $submittedAt, 'created_at' => $submittedAt, 'updated_at' => $submittedAt,
    ]);
    DB::table('review_form_field_responses')->insert(['review_form_response_id' => $response, 'review_form_field_id' => $form['field'], 'value' => '1']);
}

function roundsNote(SubmissionReviewer $seat, string $status, string $created = '2024-03-01 08:00:00'): int
{
    return DB::table('review_summaries')->insertGetId([
        'form_submission_id' => $seat->form_submission_id, 'reviewer_id' => $seat->reviewer_id, 'author_reviewer_id' => $seat->reviewer_id,
        'status' => $status, 'summary_notes' => 'Catatan', 'created_at' => $created, 'updated_at' => $created,
    ]);
}

/** @return list<array<string, mixed>> */
function roundsOf(FormSubmission $submission): array
{
    return DB::table('review_rounds')->where('form_submission_id', $submission->id)->orderBy('number')
        ->get(['id', 'number', 'kind', 'outcome', 'completed_at', 'created_at'])->map(static fn (object $row): array => (array) $row)->all();
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture('submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files');
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian']]);
    (new MigrateFormsV1)->run(legacyContext());

    $at = CarbonImmutable::parse('2023-01-01 00:00:00');
    $writer = new EvaluationFormWriter;
    $form = $writer->form('Evaluasi Proposal Penelitian (v1)', $at);
    $version = $writer->version($form, 1, $at);
    $field = $writer->field($version, 1, new EvaluationField('radio', 'Kebaruan', null, true, [new EvaluationOption('A (1)', '1', false)]), $at);
    $writer->attach(new EvaluationLink(FormV1Structure::forType(1)->submitStepId, $form, 1, true, true));
    $this->evaluationForm = ['form' => $form, 'version' => $version, 'field' => $field['field']];
});

it('closes the rounds of a decided submission', function () {
    $submission = roundsSubmission('approved', 10);
    $holder = roundsSeat($submission, 'completed');
    $other = roundsSeat($submission, 'not_required');
    roundsSheet($holder, '2024-02-01 08:00:00');
    $note = roundsNote($holder, 'resolved');
    DB::table('review_comments')->insert(['review_summary_id' => $note, 'user_id' => $submission->submitted_by, 'comment_text' => 'Perbaikan', 'created_at' => '2024-07-01 08:00:00']);

    roundsRun();

    $rounds = roundsOf($submission);
    $participants = static fn (int $round): array => DB::table('review_round_participants')->where('review_round_id', $round)->orderBy('submission_reviewer_id')
        ->get(['submission_reviewer_id', 'finished_at', 'kind'])->map(static fn (object $row): array => (array) $row)->all();
    expect(array_map(static fn (array $r): array => [$r['number'], $r['kind'], $r['outcome'], $r['completed_at']], $rounds))->toBe([
        [1, 'assessment', 'needs_revision', '2024-03-01 08:00:00'],
        [2, 'recheck', 'ready', '2024-07-01 08:00:00'],
    ])
        ->and($rounds[0]['created_at'])->toBe('2024-01-02 08:00:00')
        ->and($participants($rounds[0]['id']))->toBe([
            ['submission_reviewer_id' => $holder->id, 'finished_at' => '2024-02-01 08:00:00', 'kind' => 'assessment'],
            ['submission_reviewer_id' => $other->id, 'finished_at' => '2024-03-01 08:00:00', 'kind' => 'assessment'],
        ])
        ->and($participants($rounds[1]['id']))->toBe([['submission_reviewer_id' => $holder->id, 'finished_at' => '2024-07-01 08:00:00', 'kind' => 'recheck']]);
});

it('[BR-REV-16] lets a migrated resubmitted submission be rechecked and then decided', function () {
    $submission = roundsSubmission('resubmitted', 11);
    $holder = roundsSeat($submission, 'completed');
    roundsSheet($holder, '2024-02-01 08:00:00');
    $note = roundsNote($holder, 'open');

    roundsRun();

    $user = $holder->reviewer->user;
    ResolveReviewSummary::run(ReviewSummary::findOrFail($note), $user);
    FinishReviewRound::run($holder->refresh(), $user);
    expect(DecisionReadiness::run($submission->refresh())->ready)->toBeTrue();
});

it('[BR-REV-16] lets the last reviewer of a migrated submission under review finish the round', function () {
    $submission = roundsSubmission('under_review', 12);
    $done = roundsSeat($submission, 'completed');
    roundsSheet($done, '2024-02-01 08:00:00');
    $late = roundsSeat($submission, 'pending');

    roundsRun();

    $round = DB::table('review_round_participants')->where('submission_reviewer_id', $done->id)->sole();
    expect($round->finished_at)->toBe('2024-02-01 08:00:00')
        ->and(DB::table('review_round_participants')->where('submission_reviewer_id', $late->id)->value('finished_at'))->toBeNull();

    $user = $late->reviewer->user;
    $assignment = StartEvaluationForm::run($submission, ReviewEvaluationForm::findOrFail($this->evaluationForm['form']), $user);
    SubmitEvaluationAnswers::run($assignment, new EvaluationAnswersInput([$this->evaluationForm['field'] => '1'], null), $user);
    FinishReviewRound::run($late->refresh(), $user);

    expect(roundsOf($submission)[0]['outcome'])->toBe('ready')
        ->and(DecisionReadiness::run($submission->refresh())->ready)->toBeTrue();
});

it('[BR-REV-16] concludes a running round whose reviewers all sent their sheets', function () {
    $submission = roundsSubmission('under_review', 15);
    $first = roundsSeat($submission, 'completed');
    $second = roundsSeat($submission, 'completed');
    roundsSheet($first, '2024-02-01 08:00:00');
    roundsSheet($second, '2024-02-03 08:00:00');

    roundsRun();

    $round = roundsOf($submission)[0];
    expect([$round['outcome'], $round['completed_at']])->toBe(['ready', '2024-02-03 08:00:00'])
        ->and(DecisionReadiness::run($submission->refresh())->ready)->toBeTrue();
});

it('reports a draft with reviewers instead of writing a round', function () {
    $submission = roundsSubmission('draft', 13);
    roundsSeat($submission, 'pending');

    $context = roundsRun();

    expect(roundsOf($submission))->toBe([])
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([13]);
});

it('writes no round for monev reports', function () {
    $parent = roundsSubmission('approved', 14);
    $report = FormSubmission::factory()->create(['parent_submission_id' => $parent->id, 'status' => 'submitted', 'is_submitted' => true]);
    roundsSeat($report, 'pending');

    $context = roundsRun();

    expect(DB::table('review_rounds')->count())->toBe(0)
        ->and($context->report->toJson())->toContain('"putaran"')->toContain('"review_rounds"');
});
