<?php

namespace App\LegacyMigration\Profile;

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\MigrationReport;

/**
 * Satu pemeriksaan kualitas data v1. Hanya membaca sumber; temuan masuk ke
 * laporan dengan step 'profil' dan tanpa nilai pribadi di detailnya.
 */
interface ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void;
}
