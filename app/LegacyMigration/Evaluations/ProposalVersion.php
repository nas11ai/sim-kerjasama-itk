<?php

namespace App\LegacyMigration\Evaluations;

/**
 * Satu versi Form Evaluasi proposal: satu generasi komponen v1 (Tidak Aktif lalu Aktif).
 */
final readonly class ProposalVersion
{
    /**
     * @param  list<ProposalIndicator>  $indicators  urut komponen lalu indikator
     */
    public function __construct(
        public int $number,
        public array $indicators,
    ) {}
}
