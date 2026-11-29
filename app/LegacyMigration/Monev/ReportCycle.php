<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\LegacyRow;

/**
 * Bahan satu laporan monev anak: baris monev (kursi reviewer) dan file tambahan satu pengajuan v1 di satu siklus.
 */
final readonly class ReportCycle
{
    /**
     * @param  list<LegacyRow>  $monevRows  baris submission_monevs
     * @param  list<LegacyRow>  $files  baris submission_additional_files
     */
    public function __construct(
        public int $v1SubmissionId,
        public int $typeId,
        public int $cycle,
        public array $monevRows,
        public array $files,
    ) {}
}
