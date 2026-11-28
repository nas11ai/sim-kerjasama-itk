<?php

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DummyUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
});

test('DatabaseSeeder runs ReferenceDataSeeder (Permission + Organization) before DummyUser', function () {
    $database = file_get_contents((new ReflectionClass(DatabaseSeeder::class))->getFileName());
    $reference = file_get_contents((new ReflectionClass(ReferenceDataSeeder::class))->getFileName());

    expect($reference)->toContain('PermissionSeeder::class')
        ->and($reference)->toContain('OrganizationSeeder::class')
        ->and(strpos($database, 'ReferenceDataSeeder::class'))->toBeLessThan(strpos($database, 'DummyUserSeeder::class'));
});

test('Role Permission and DummyUser seeders are idempotent when re-run together', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(PermissionSeeder::class);
    $this->seed(DummyUserSeeder::class);

    $this->seed(RoleSeeder::class);
    $this->seed(PermissionSeeder::class);
    $this->seed(DummyUserSeeder::class);

    expect(Permission::query()->where('guard_name', PermissionSeeder::GUARD)->whereIn('name', PermissionSeeder::PERMISSIONS)->count())
        ->toBe(count(PermissionSeeder::PERMISSIONS))
        ->and(Role::findByName('admin', PermissionSeeder::GUARD)->permissions)->toHaveCount(count(PermissionSeeder::PERMISSIONS))
        ->and(Role::findByName('Admin', PermissionSeeder::GUARD)->permissions)->toHaveCount(count(PermissionSeeder::PERMISSIONS));
});
