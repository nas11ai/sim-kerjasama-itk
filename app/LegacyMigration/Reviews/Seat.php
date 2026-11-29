<?php

namespace App\LegacyMigration\Reviews;

/**
 * Satu kursi reviewer v2: baris reviewer_submission_revisions pemenang beserta baris ganda orang yang sama.
 */
final readonly class Seat
{
    /**
     * @param  list<int>  $loserIds
     */
    public function __construct(
        public int $winnerId,
        public array $loserIds,
        public int $submissionId,
        public int $reviewerId,
    ) {}
}
