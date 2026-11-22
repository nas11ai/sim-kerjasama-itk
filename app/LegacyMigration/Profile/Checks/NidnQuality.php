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
 * NIDN kosong ('', '-', hanya angka nol) dilaporkan sebagai kosong dan tidak
 * ikut dihitung ganda. Nilai NIDN tidak pernah masuk laporan.
 */
final class NidnQuality implements ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void
    {
        $groups = [];
        $rows = $source->table('user_profiles')->select('id', 'nidn')->orderBy('id')->get();

        ProfileRows::each($report, 'user_profiles', $rows, function (LegacyRow $profile) use ($report, &$groups): void {
            $nidn = trim($profile->nullableString('nidn') ?? '');
            if ($nidn === '' || $nidn === '-' || preg_match('/^0+$/', $nidn) === 1) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::MissingNidn, 'user_profiles', $profile->id(), 'nidn kosong'));

                return;
            }
            $groups[$nidn][] = $profile->id();
        });

        foreach ($groups as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            foreach ($ids as $id) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::DuplicateNidn, 'user_profiles', $id, 'grup '.count($ids).' profil'));
            }
        }
    }
}
