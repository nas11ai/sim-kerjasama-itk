<?php

use App\LegacyMigration\Exceptions\InvalidRule;
use App\LegacyMigration\Exceptions\MissingSchemeLimits;
use App\LegacyMigration\SchemeLimits;

it('treats an entry with any null value as absent', function () {
    $limits = SchemeLimits::of([
        7 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null],
        8 => ['max_budget' => 1_000, 'max_members' => null, 'duration_months' => 12],
    ]);

    expect($limits->for(7))->toBeNull()
        ->and($limits->for(8))->toBeNull()
        ->and($limits->for(99))->toBeNull();
});

it('returns the owner limits of a filled entry', function () {
    $limits = SchemeLimits::of([51 => ['max_budget' => 50_000_000, 'max_members' => 4, 'duration_months' => 12]]);

    expect($limits->for(51))->toBe(['max_budget' => 50_000_000, 'max_members' => 4, 'duration_months' => 12]);
});

it('accepts zero members because zero means unlimited', function () {
    $limits = SchemeLimits::of([51 => ['max_budget' => 1, 'max_members' => 0, 'duration_months' => 1]]);

    expect($limits->for(51)['max_members'])->toBe(0);
});

it('rejects values that are not positive ints', function (array $entry) {
    expect(fn () => SchemeLimits::of([7 => $entry]))->toThrow(InvalidRule::class, 'schemes#7');
})->with([
    'zero budget' => [['max_budget' => 0, 'max_members' => 1, 'duration_months' => 1]],
    'string budget' => [['max_budget' => '5', 'max_members' => 1, 'duration_months' => 1]],
    'negative members' => [['max_budget' => 1, 'max_members' => -1, 'duration_months' => 1]],
    'zero duration' => [['max_budget' => 1, 'max_members' => 1, 'duration_months' => 0]],
    'float duration' => [['max_budget' => 1, 'max_members' => 1, 'duration_months' => 1.5]],
    'unknown key' => [['max_budget' => 1, 'max_members' => 1, 'duration_months' => 1, 'extra' => 1]],
]);

it('loads the owner template with every value null', function () {
    $limits = SchemeLimits::fromFile(database_path('legacy/schemes.php'));

    expect($limits->for(7))->toBeNull();
});

it('lists exactly the 21 active v1 schemes in the real file', function () {
    $keys = array_keys(require database_path('legacy/schemes.php'));

    expect($keys)->toBe([7, 10, 18, 22, 25, 34, 35, 36, 37, 38, 39, 40, 41, 46, 48, 49, 51, 52, 57, 59, 61]);
});

it('fails clearly when the file is missing', function () {
    expect(fn () => SchemeLimits::fromFile('/nonexistent/schemes.php'))->toThrow(InvalidRule::class);
});

it('words the missing-limits message with ids only', function () {
    expect(MissingSchemeLimits::for([7, 10])->getMessage())
        ->toBe('schemes#7, #10: batas skema aktif belum diisi di database/legacy/schemes.php');
});
