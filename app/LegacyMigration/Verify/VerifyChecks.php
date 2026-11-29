<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\Verify\Invariants\AccessInvariants;
use App\LegacyMigration\Verify\Invariants\AnnouncementInvariants;
use App\LegacyMigration\Verify\Invariants\IdentityInvariants;
use App\LegacyMigration\Verify\Invariants\OutputInvariants;
use App\LegacyMigration\Verify\Invariants\ReviewInvariants;
use App\LegacyMigration\Verify\Invariants\SubmissionInvariants;
use App\LegacyMigration\Verify\Reconciliation\FileManifest;
use App\LegacyMigration\Verify\Reconciliation\FundsPerPeriod;
use App\LegacyMigration\Verify\Reconciliation\RowCounts;
use App\LegacyMigration\Verify\Reconciliation\StatusPerPeriod;
use App\LegacyMigration\Verify\Reconciliation\TableCoverage;

/**
 * Pemeriksaan legacy:verify menurut urutan jalannya (rekonsiliasi, invarian, lalu contoh uji pemilik), di-resolve
 * dari container seperti StepRegistry. Tidak final supaya test bisa menggantinya dengan daftar palsu.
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
            app(SubmissionInvariants::class),
            app(ReviewInvariants::class),
            app(AccessInvariants::class),
            app(OutputInvariants::class),
            app(IdentityInvariants::class),
            app(AnnouncementInvariants::class),
            app(OwnerSamples::class),
        ];
    }
}
