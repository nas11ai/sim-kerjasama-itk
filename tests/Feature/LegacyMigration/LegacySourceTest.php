<?php

use App\LegacyMigration\LegacySource;
use Illuminate\Support\Facades\DB;

it('reads legacy tables through the legacy connection', function () {
    legacyFixture('users');
    legacyInsert('users', [['id' => 1, 'email' => 'a@itk.ac.id', 'password' => 'x']]);

    $source = app(LegacySource::class);

    expect($source->count('users'))->toBe(1)
        ->and($source->tables())->toBe(['users'])
        ->and($source->columns('users'))->toContain('email', 'role_id');
});

it('lists only the tables of the current schema', function () {
    legacyFixture('users');
    DB::connection(LegacySource::CONNECTION)->statement("attach database ':memory:' as lain");
    DB::connection(LegacySource::CONNECTION)->statement('create table lain.roles (id integer primary key)');

    expect(app(LegacySource::class)->tables())->toBe(['users']);
});
