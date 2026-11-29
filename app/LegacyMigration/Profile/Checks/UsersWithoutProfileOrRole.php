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

final class UsersWithoutProfileOrRole implements ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void
    {
        $profiled = [];
        ProfileRows::each($report, 'user_profiles', $source->table('user_profiles')->select('id', 'user_id')->get(), function (LegacyRow $profile) use (&$profiled): void {
            $userId = $profile->nullableInt('user_id');
            if ($userId !== null) {
                $profiled[$userId] = true;
            }
        });

        $roles = [];
        ProfileRows::each($report, 'roles', $source->table('roles')->select('id')->get(), function (LegacyRow $role) use (&$roles): void {
            $roles[$role->id()] = true;
        });

        $users = $source->table('users')->select('id', 'role_id')->orderBy('id')->get();
        ProfileRows::each($report, 'users', $users, function (LegacyRow $user) use ($report, $profiled, $roles): void {
            if (!isset($profiled[$user->id()])) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::UserWithoutProfile, 'users', $user->id(), 'tidak ada baris user_profiles'));
            }
            $roleId = $user->nullableInt('role_id');
            if ($roleId === null || !isset($roles[$roleId])) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::UserWithoutRole, 'users', $user->id(), 'role_id kosong atau tidak ada di roles'));
            }
        });
    }
}
