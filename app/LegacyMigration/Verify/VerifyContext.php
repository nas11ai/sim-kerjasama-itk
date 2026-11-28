<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\MigrationReport;

/** Yang dibutuhkan setiap pemeriksaan: sumber v1, laporan verify, dan laporan legacy:migrate yang diperiksa. */
final readonly class VerifyContext
{
    public function __construct(
        public LegacySource $source,
        public MigrationReport $report,
        public MigrateReportJson $migrate,
    ) {}
}
