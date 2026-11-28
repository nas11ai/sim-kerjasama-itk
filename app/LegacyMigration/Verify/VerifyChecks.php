<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\Verify\Reconciliation\FileManifest;
use App\LegacyMigration\Verify\Reconciliation\FundsPerPeriod;
use App\LegacyMigration\Verify\Reconciliation\RowCounts;
use App\LegacyMigration\Verify\Reconciliation\StatusPerPeriod;
use App\LegacyMigration\Verify\Reconciliation\TableCoverage;

/**
 * Pemeriksaan legacy:verify menurut urutan jalannya (rekonsiliasi, lalu invarian), di-resolve dari container seperti
 * StepRegistry. Tidak final supaya test bisa menggantinya dengan daftar palsu.
 */
class VerifyChecks
{
    /**
     * @return list<VerifyCheck>
     */
    public function all(): array
    {
        return [
            app(RowCounts::class),
            app(FundsPerPeriod::class),
            app(StatusPerPeriod::class),
            app(FileManifest::class),
            app(TableCoverage::class),
        ];
    }
}
