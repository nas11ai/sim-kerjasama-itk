<?php

namespace App\LegacyMigration\Profile\Checks;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Profile\ProfileCheck;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

final class UsersWithoutProfileOrRole implements ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void
    {
        $profiled = [];
        foreach ($source->table('user_profiles')->select('id', 'user_id')->get() as $row) {
            $userId = LegacyRow::of('user_profiles', $row)->nullableInt('user_id');
            if ($userId !== null) {
                $profiled[$userId] = true;
            }
        }

        $roles = [];
        foreach ($source->table('roles')->select('id')->get() as $row) {
            $roles[LegacyRow::of('roles', $row)->id()] = true;
        }

        foreach ($source->table('users')->select('id', 'role_id')->orderBy('id')->get() as $row) {
            $user = LegacyRow::of('users', $row);
            if (!isset($profiled[$user->id()])) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::UserWithoutProfile, 'users', $user->id(), 'tidak ada baris user_profiles'));
            }
            $roleId = $user->nullableInt('role_id');
            if ($roleId === null || !isset($roles[$roleId])) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::UserWithoutRole, 'users', $user->id(), 'role_id kosong atau tidak ada di roles'));
            }
        }
    }
}
