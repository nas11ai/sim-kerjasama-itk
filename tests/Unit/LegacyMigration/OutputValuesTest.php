<?php

use App\LegacyMigration\Outputs\OutputValues;

it('takes the first four digit year', function (string $text, ?int $year, bool $derived) {
    expect(OutputValues::year($text))->toBe([$year, $derived]);
})->with([
    ['2024', 2024, false], ['2024 (submitted)', 2024, true], ['2024/2025', 2024, true], ['januari 2023', 2023, true],
    ['Belum terbit', null, false], ['-', null, false], ['24', null, false], ['', null, false], ['12024', null, false],
]);

it('reads the year of a date', function () {
    expect(OutputValues::yearOfDate('2026-02-03'))->toBe(2026)
        ->and(OutputValues::yearOfDate('2026-2-3'))->toBeNull()
        ->and(OutputValues::yearOfDate(null))->toBeNull();
});

it('keeps only http urls', function () {
    expect(OutputValues::url('https://a.id/x'))->toBe('https://a.id/x')
        ->and(OutputValues::url(' http://a.id '))->toBe('http://a.id')
        ->and(OutputValues::url('www.a.id'))->toBeNull()
        ->and(OutputValues::url('-'))->toBeNull()
        ->and(OutputValues::url('.'))->toBeNull()
        ->and(OutputValues::url(null))->toBeNull();
});

it('keeps only Y-m-d dates', function () {
    expect(OutputValues::date('2026-02-03'))->toBe('2026-02-03')
        ->and(OutputValues::date('2026-2-3'))->toBeNull()
        ->and(OutputValues::date('2026-02-30'))->toBeNull()
        ->and(OutputValues::date(''))->toBeNull();
});

it('trims text and turns empty into null', function () {
    expect(OutputValues::text('  a b '))->toBe('a b')
        ->and(OutputValues::text('   '))->toBeNull()
        ->and(OutputValues::text(null))->toBeNull();
});
