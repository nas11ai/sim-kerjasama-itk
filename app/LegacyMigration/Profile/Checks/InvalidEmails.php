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

final class InvalidEmails implements ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void
    {
        $rows = $source->table('users')->select('id', 'email')->orderBy('id')->get();

        ProfileRows::each($report, 'users', $rows, function (LegacyRow $user) use ($report): void {
            if (filter_var(trim($user->nullableString('email') ?? ''), FILTER_VALIDATE_EMAIL) !== false) {
                return;
            }
            $report->add(new Finding(DataProfiler::STEP, FindingCode::InvalidEmail, 'users', $user->id(), 'format email tidak valid'));
        });
    }
}
