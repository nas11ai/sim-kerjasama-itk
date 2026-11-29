<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;

/**
 * Yang dibutuhkan setiap pemeriksaan: sumber v1, laporan verify, laporan legacy:migrate yang diperiksa, dan berkas
 * aturan yang sama dengan migrasinya, supaya sisi v1 dibaca sesudah `fix` seperti langkahnya (B37).
 */
final readonly class VerifyContext
{
    public function __construct(
        public LegacySource $source,
        public MigrationReport $report,
        public MigrateReportJson $migrate,
        public RuleBook $rules,
    ) {}
}
