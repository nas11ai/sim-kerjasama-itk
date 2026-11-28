<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use App\LegacyMigration\Exceptions\MissingMapping;
use App\LegacyMigration\IdMap;

it('finds what it recorded', function () {
    $map = app(IdMap::class);
    $map->record('submissions', 1016, 'form_submissions', 5);
    $map->recordMany('users', 'users', [2 => 40, 3 => 41]);

    expect($map->find('submissions', 1016, 'form_submissions'))->toBe(5)
        ->and($map->require('users', 3, 'users'))->toBe(41)
        ->and($map->find('users', 99, 'users'))->toBeNull();
});

it('names the missing source row', fn () => expect(fn () => app(IdMap::class)->require('user_profiles', 2, 'user_profiles'))
    ->toThrow(MissingMapping::class, 'user_profiles#2 belum dipetakan ke user_profiles'));

it('sees rows recorded after its cache was loaded', function () {
    $map = app(IdMap::class);
    $map->find('users', 1, 'users');
    $map->record('users', 1, 'users', 9);

    expect($map->find('users', 1, 'users'))->toBe(9);
});

it('records 501 mappings and finds the last one', function () {
    $map = app(IdMap::class);
    $map->recordMany('t', 'u', array_combine(range(1, 501), range(1001, 1501)));

    expect($map->find('t', 501, 'u'))->toBe(1501)
        ->and(DB::table('legacy_id_maps')->count())->toBe(501);
});

it('fails on recording the same pair twice', function () {
    $map = app(IdMap::class);
    $map->record('users', 1, 'users', 1);

    expect(fn () => $map->record('users', 1, 'users', 2))->toThrow(QueryException::class);
});
