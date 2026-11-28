<?php

use App\LegacyMigration\LegacySource;
use Illuminate\Database\QueryException;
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

it('refuses writes through the legacy connection once the source is used', function () {
    legacyFixture('users');
    app(LegacySource::class)->count('users');

    expect(fn () => DB::connection(LegacySource::CONNECTION)->table('users')->insert(['id' => 1]))
        ->toThrow(QueryException::class);
});

it('guards a fresh connection after a purge', function () {
    legacyFixture('users');
    app(LegacySource::class)->count('users');
    legacyFixture('users');
    app(LegacySource::class)->count('users');

    expect(fn () => DB::connection(LegacySource::CONNECTION)->table('users')->insert(['id' => 1]))
        ->toThrow(QueryException::class);
});
