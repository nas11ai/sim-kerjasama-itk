<?php

namespace App\LegacyMigration;

/**
 * Satu langkah migrasi. Runner membungkusnya dalam transaksi tanpa event model.
 */
interface Step
{
    public function name(): string;

    public function run(MigrationContext $context): void;
}
