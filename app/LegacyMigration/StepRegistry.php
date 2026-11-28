<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Steps\MigrateBudgetComponents;
use App\LegacyMigration\Steps\MigrateOrganizations;
use App\LegacyMigration\Steps\MigrateProfiles;
use App\LegacyMigration\Steps\MigrateReviewers;
use App\LegacyMigration\Steps\MigrateSchemeCatalog;
use App\LegacyMigration\Steps\MigrateUsers;

/**
 * Daftar langkah menurut urutan dependensi FK: organisasi dan acuan dulu,
 * lalu akun, profil (butuh akun dan organisasi), terakhir reviewer (butuh profil).
 * Langkah di-resolve dari container; SchemeLimits di-bind dari database/legacy/schemes.php.
 */
final class StepRegistry
{
    /**
     * @return list<Step>
     */
    public function steps(): array
    {
        return [
            app(MigrateOrganizations::class),
            app(MigrateBudgetComponents::class),
            app(MigrateSchemeCatalog::class),
            app(MigrateUsers::class),
            app(MigrateProfiles::class),
            app(MigrateReviewers::class),
        ];
    }
}
