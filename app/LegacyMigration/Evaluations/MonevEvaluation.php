<?php

namespace App\LegacyMigration\Evaluations;

/**
 * Satu Form Evaluasi monev per (jenis v1, monev v1) beserta siklus Form v1 tempat ia dipasang (keputusan builder 4).
 */
final readonly class MonevEvaluation
{
    /**
     * @param  list<MonevVersion>  $versions  urut (version, id) kuesioner
     */
    public function __construct(
        public int $typeId,
        public int $monevId,
        public string $title,
        public int $cycle,
        public bool $active,
        public array $versions,
    ) {}
}
