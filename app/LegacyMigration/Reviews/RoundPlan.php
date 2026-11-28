<?php

namespace App\LegacyMigration\Reviews;

use App\Enums\ReviewRoundKind;
use App\Models\ReviewRound;
use App\States\Submission\Approved;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Rejected;
use App\States\Submission\Resubmitted;
use App\States\Submission\Submitted;
use App\States\Submission\UnderReview;

/**
 * Putaran review dari keadaan akhir v1 (keputusan builder 1 dan 10). Bukan rekonstruksi riwayat v1: pengajuan yang sudah
 * diputus atau Perlu Revisi mendapat putaran selesai; yang masih menunggu mendapat satu putaran berjalan, supaya
 * reviewer bisa menekan Selesai dan pengajuan bisa diputuskan (BR-REV-16, DecisionReadiness).
 */
final class RoundPlan
{
    /**
     * outcome null = putaran berjalan; finished = semua peserta Selesai.
     *
     * @return list<array{kind: ReviewRoundKind, outcome: ?string, participants: 'all'|'note_holders', finished: bool}>
     */
    public static function for(string $status, bool $hasNotes): array
    {
        $assessed = self::round(ReviewRoundKind::Assessment, ReviewRound::OUTCOME_NEEDS_REVISION, 'all');

        return match ($status) {
            Approved::$name, Rejected::$name => $hasNotes
                ? [$assessed, self::round(ReviewRoundKind::Recheck, ReviewRound::OUTCOME_READY, 'note_holders')]
                : [self::round(ReviewRoundKind::Assessment, ReviewRound::OUTCOME_READY, 'all')],
            NeedsRevision::$name => [$assessed],
            // Tanpa catatan terbuka putaran pemeriksaan tidak punya peserta, jadi langsung siap (seperti backfill rilis P1).
            Resubmitted::$name => [$assessed, $hasNotes
                ? self::round(ReviewRoundKind::Recheck, null, 'note_holders')
                : self::round(ReviewRoundKind::Recheck, ReviewRound::OUTCOME_READY, 'note_holders')],
            UnderReview::$name, Submitted::$name => [self::round(ReviewRoundKind::Assessment, null, 'all')],
            default => [],
        };
    }

    /**
     * @param  'all'|'note_holders'  $participants
     * @return array{kind: ReviewRoundKind, outcome: ?string, participants: 'all'|'note_holders', finished: bool}
     */
    private static function round(ReviewRoundKind $kind, ?string $outcome, string $participants): array
    {
        return ['kind' => $kind, 'outcome' => $outcome, 'participants' => $participants, 'finished' => $outcome !== null];
    }
}
