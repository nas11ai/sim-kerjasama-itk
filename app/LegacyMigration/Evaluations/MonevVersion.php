<?php

namespace App\LegacyMigration\Evaluations;

use Carbon\CarbonImmutable;

/**
 * Satu kuesioner v1 sebagai satu versi Form Evaluasi monev; field Hasil Monev ditambahkan penulisnya di akhir.
 */
final readonly class MonevVersion
{
    /**
     * @param  list<MonevQuestion>  $questions  urut id
     */
    public function __construct(
        public int $questionnaireId,
        public int $number,
        public CarbonImmutable $at,
        public array $questions,
    ) {}
}
