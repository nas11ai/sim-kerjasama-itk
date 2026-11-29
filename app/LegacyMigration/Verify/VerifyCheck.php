<?php

namespace App\LegacyMigration\Verify;

/**
 * Satu pemeriksaan legacy:verify. Hanya membaca; temuannya memakai step = name().
 */
interface VerifyCheck
{
    public function name(): string;

    public function run(VerifyContext $c): void;
}
