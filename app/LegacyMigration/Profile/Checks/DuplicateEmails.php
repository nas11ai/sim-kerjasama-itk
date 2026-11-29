<?php

namespace App\LegacyMigration\Profile\Checks;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Profile\ProfileCheck;
use App\LegacyMigration\Profile\ProfileRows;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

/**
 * Email yang sama setelah trim dan huruf kecil (desain §3). Alamat tidak
 * pernah masuk laporan, hanya ukuran grupnya.
 */
final class DuplicateEmails implements ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void
    {
        $groups = [];
        $rows = $source->table('users')->select('id', 'email')->orderBy('id')->get();

        ProfileRows::each($report, 'users', $rows, function (LegacyRow $user) use (&$groups): void {
            $email = mb_strtolower(trim($user->nullableString('email') ?? ''));
            if ($email === '') {
                return;
            }
            $groups[$email][] = $user->id();
        });

        foreach ($groups as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            foreach ($ids as $id) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::DuplicateEmail, 'users', $id, 'grup '.count($ids).' akun'));
            }
        }
    }
}
