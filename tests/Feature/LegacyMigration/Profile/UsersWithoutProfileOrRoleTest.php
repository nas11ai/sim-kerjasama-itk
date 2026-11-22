<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\UsersWithoutProfileOrRole;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('flags users without a profile and users without a valid role', function () {
    legacyFixture('users', 'user_profiles', 'roles');
    legacyInsert('roles', [['id' => 1]]);
    legacyInsert('users', [['id' => 1, 'role_id' => 1], ['id' => 2, 'role_id' => 1], ['id' => 3, 'role_id' => null], ['id' => 4, 'role_id' => 99]]);
    legacyInsert('user_profiles', [['id' => 1, 'user_id' => 1], ['id' => 2, 'user_id' => 3], ['id' => 3, 'user_id' => 4]]);
    $report = new MigrationReport;

    (new UsersWithoutProfileOrRole)->run(app(LegacySource::class), $report);

    expect(ids($report, FindingCode::UserWithoutProfile))->toBe([2])
        ->and(ids($report, FindingCode::UserWithoutRole))->toBe([3, 4]);
});

it('reports nothing for complete users', function () {
    legacyFixture('users', 'user_profiles', 'roles');
    legacyInsert('roles', [['id' => 1]]);
    legacyInsert('users', [['id' => 1, 'role_id' => 1]]);
    legacyInsert('user_profiles', [['id' => 1, 'user_id' => 1]]);
    $report = new MigrationReport;

    (new UsersWithoutProfileOrRole)->run(app(LegacySource::class), $report);

    expect($report->findings())->toBe([]);
});
