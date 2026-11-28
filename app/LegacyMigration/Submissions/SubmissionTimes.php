<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\LegacyRow;
use Carbon\CarbonImmutable;

/**
 * created_at dan updated_at pengajuan v1. created_at kosong (v1 punya dua) diturunkan berurutan dari updated_at v1,
 * open_time periodenya, lalu jangkar Form v1 (BR-FE-11: tidak pernah lebih muda dari field Form v1); updated_at kosong
 * memakai created_at hasilnya. Nilai yang sama dipakai isian dan entri audit submit.
 */
final readonly class SubmissionTimes
{
    /**
     * @param  string|null  $derivedFrom  sumber created_at bila diturunkan
     */
    private function __construct(
        public CarbonImmutable $created,
        public CarbonImmutable $updated,
        public ?string $derivedFrom,
    ) {}

    public static function of(LegacyRow $row, ?CarbonImmutable $periodOpen, CarbonImmutable $anchor): self
    {
        $created = $row->utcDateTime('created_at');
        $updated = $row->utcDateTime('updated_at');
        [$at, $from] = match (true) {
            $created !== null => [$created, null],
            $updated !== null => [$updated, 'updated_at'],
            $periodOpen !== null => [$periodOpen, 'open_time periode'],
            default => [$anchor, 'jangkar Form v1'],
        };

        return new self($at, $updated ?? $at, $from);
    }
}
