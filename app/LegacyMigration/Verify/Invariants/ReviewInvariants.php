<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use App\Models\FormSubmission;
use App\Models\ReviewRound;
use App\States\Submission\Approved;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Rejected;
use App\States\Submission\Resubmitted;
use App\States\Submission\UnderReview;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Review pengajuan induk hasil migrasi: kursi reviewer aktif dan putaran yang membuat pengajuan bisa diputuskan.
 */
final class ReviewInvariants implements VerifyCheck
{
    public const NAME = 'invarian-review';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $findings = new InvariantFindings($c, self::NAME);
        $statuses = [UnderReview::$name, NeedsRevision::$name, Resubmitted::$name, Approved::$name, Rejected::$name];
        $submissions = MigratedScope::parents()->whereIn('status', $statuses)->with([
            'activeSubmissionReviewers:id,form_submission_id,status',
            'reviewRounds' => static fn (Relation $rounds) => $rounds->orderBy('number'),
            'reviewRounds.participants:id,review_round_id',
        ]);
        foreach ($submissions->lazyById(MigratedScope::CHUNK) as $submission) {
            $this->check($findings, $submission);
        }
    }

    private function check(InvariantFindings $findings, FormSubmission $submission): void
    {
        $status = MigratedScope::statusOf($submission);
        if ($submission->activeSubmissionReviewers->isEmpty()) {
            $this->unseated($findings, $submission, $status);
        }
        $awaitsRound = $submission->status instanceof UnderReview || $submission->status instanceof Resubmitted;
        if ($awaitsRound && !self::canProceed($submission)) {
            $findings->violation('form_submissions', $submission->id, "BR-REV-16: {$status} tanpa putaran berjalan berpeserta dan belum siap diputuskan");
        }
    }

    /**
     * ADR 0020 butir 3 — keputusan v1 tanpa penugasan reviewer sah dan tidak dibuka ulang; review berjalan butuh
     * reviewer aktif (BR-REV-01).
     */
    private function unseated(InvariantFindings $findings, FormSubmission $submission, string $status): void
    {
        if ($submission->status instanceof Approved || $submission->status instanceof Rejected) {
            $findings->accepted('form_submissions', $submission->id, "ADR 0020 butir 3: {$status} tanpa reviewer aktif");

            return;
        }
        $findings->violation('form_submissions', $submission->id, "BR-REV-01: {$status} tanpa reviewer aktif");
    }

    /**
     * Keputusan builder MIG-4 butir 1: putaran berjalan berpeserta, atau putaran terakhir sudah selesai `ready`
     * (siap diputuskan, DecisionReadiness). Tanpa keduanya pengajuan macet.
     */
    private static function canProceed(FormSubmission $submission): bool
    {
        $rounds = $submission->reviewRounds;
        $open = $rounds->first(static fn (ReviewRound $round): bool => $round->completed_at === null);
        if ($open !== null) {
            return $open->participants->isNotEmpty();
        }

        return $rounds->last()?->outcome === ReviewRound::OUTCOME_READY;
    }
}
