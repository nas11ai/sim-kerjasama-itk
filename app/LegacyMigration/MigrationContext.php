<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Files\LegacyFiles;
use App\LegacyMigration\Report\MigrationReport;

/**
 * Peralatan bersama semua langkah dalam satu kali jalan. Buang konteks ini sesudah
 * jalan yang gagal, jangan dipakai ulang: cache IdMap bisa memuat pemetaan yang sudah di-rollback.
 */
final readonly class MigrationContext
{
    public function __construct(
        public LegacySource $source,
        public IdMap $ids,
        public ArchiveWriter $archive,
        public MigrationReport $report,
        public RuleBook $rules,
        public LegacyFiles $files,
    ) {}
}
