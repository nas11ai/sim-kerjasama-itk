<?php

use App\Enums\ReviewRoundKind;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Verify\Invariants\ReviewInvariants;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\ReviewRound;
use App\Models\SubmissionReviewer;
use App\States\Submission\Approved;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Rejected;
use App\States\Submission\Resubmitted;
use App\States\Submission\UnderReview;
use Illuminate\Support\Facades\DB;

function reviewInvariantsSeat(FormSubmission $submission, string $status = 'active'): int
{
    return SubmissionReviewer::create([
        'form_submission_id' => $submission->id, 'reviewer_id' => Reviewer::factory()->create()->id,
        'evaluation_status' => 'pending', 'status' => $status,
    ])->id;
}

/**
 * @param  list<int>  $seats  peserta putaran
 */
function reviewInvariantsRound(FormSubmission $submission, int $number, ?string $outcome, array $seats = []): void
{
    $round = DB::table('review_rounds')->insertGetId([
        'form_submission_id' => $submission->id, 'number' => $number, 'kind' => ReviewRoundKind::Assessment->value,
        'outcome' => $outcome, 'completed_at' => $outcome === null ? null : now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ($seats as $seat) {
        DB::table('review_round_participants')->insert(['review_round_id' => $round, 'submission_reviewer_id' => $seat, 'created_at' => now(), 'updated_at' => now()]);
    }
}

function reviewInvariantsSubmission(int $legacyId, string $status): FormSubmission
{
    return FormSubmission::factory()->create(['legacy_id' => $legacyId, 'status' => $status, 'is_submitted' => true]);
}

it('accepts decided submissions without reviewers but not running ones', function () {
    $approved = reviewInvariantsSubmission(40, Approved::class);
    $rejected = reviewInvariantsSubmission(41, Rejected::class);
    reviewInvariantsSeat($rejected, 'replaced');
    $revising = reviewInvariantsSubmission(42, NeedsRevision::class);
    reviewInvariantsSeat(reviewInvariantsSubmission(43, Approved::class));
    reviewInvariantsSeat(reviewInvariantsSubmission(44, NeedsRevision::class));
    FormSubmission::factory()->create(['status' => NeedsRevision::class, 'is_submitted' => true]);

    $report = legacyVerify(app(ReviewInvariants::class));

    expect(verifyLines($report, FindingCode::AcceptedException))->toBe([
        "form_submissions#{$approved->id}: ADR 0020 butir 3: approved tanpa reviewer aktif",
        "form_submissions#{$rejected->id}: ADR 0020 butir 3: rejected tanpa reviewer aktif",
    ])->and(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "form_submissions#{$revising->id}: BR-REV-01: needs_revision tanpa reviewer aktif",
    ]);
});

it('flags a running review without an open round', function () {
    $open = reviewInvariantsSubmission(50, UnderReview::class);
    reviewInvariantsRound($open, 1, null, [reviewInvariantsSeat($open)]);
    $roundless = reviewInvariantsSubmission(51, UnderReview::class);
    reviewInvariantsSeat($roundless);
    $ready = reviewInvariantsSubmission(52, Resubmitted::class);
    $seat = reviewInvariantsSeat($ready);
    reviewInvariantsRound($ready, 1, ReviewRound::OUTCOME_NEEDS_REVISION, [$seat]);
    reviewInvariantsRound($ready, 2, ReviewRound::OUTCOME_READY);
    $empty = reviewInvariantsSubmission(53, Resubmitted::class);
    $emptySeat = reviewInvariantsSeat($empty);
    reviewInvariantsRound($empty, 1, ReviewRound::OUTCOME_NEEDS_REVISION, [$emptySeat]);
    reviewInvariantsRound($empty, 2, null);
    $stale = reviewInvariantsSubmission(54, UnderReview::class);
    reviewInvariantsRound($stale, 1, ReviewRound::OUTCOME_NEEDS_REVISION, [reviewInvariantsSeat($stale)]);

    expect(verifyLines(legacyVerify(app(ReviewInvariants::class)), FindingCode::InvariantViolation))->toBe([
        "form_submissions#{$roundless->id}: BR-REV-16: under_review tanpa putaran berjalan berpeserta dan belum siap diputuskan",
        "form_submissions#{$empty->id}: BR-REV-16: resubmitted tanpa putaran berjalan berpeserta dan belum siap diputuskan",
        "form_submissions#{$stale->id}: BR-REV-16: under_review tanpa putaran berjalan berpeserta dan belum siap diputuskan",
    ]);
});
