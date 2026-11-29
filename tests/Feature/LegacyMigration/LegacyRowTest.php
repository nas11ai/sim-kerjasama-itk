<?php

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use App\LegacyMigration\LegacyRow;

it('reads numeric strings from MariaDB and ints from SQLite alike', function () {
    $row = LegacyRow::of('users', (object) ['id' => '7', 'role_id' => '6', 'user_status_id' => 1]);

    expect($row->id())->toBe(7)
        ->and($row->int('role_id'))->toBe(6)
        ->and($row->int('user_status_id'))->toBe(1);
});

it('rejects a non-numeric int without echoing the value', function () {
    $row = LegacyRow::of('users', (object) ['id' => 7, 'role_id' => 'rahasia']);

    expect(fn () => $row->int('role_id'))->toThrow(InvalidLegacyValue::class, 'users#7.role_id');

    try {
        $row->int('role_id');
    } catch (InvalidLegacyValue $e) {
        expect($e->getMessage())->not->toContain('rahasia');
    }
});

it('treats empty strings as null for nullable ints', function () {
    expect(LegacyRow::of('t', (object) ['id' => 1, 'x' => ''])->nullableInt('x'))->toBeNull();
});

it('treats MariaDB zero dates as null', function (string $zero) {
    expect(LegacyRow::of('t', (object) ['id' => 1, 'd' => $zero])->utcDateTime('d'))->toBeNull();
})->with(['0000-00-00 00:00:00', '0000-00-00']);

it('reads Laravel timestamps as UTC', function () {
    $d = LegacyRow::of('t', (object) ['id' => 1, 'd' => '2024-02-20 04:11:55'])->utcDateTime('d');

    expect($d->timezoneName)->toBe('Asia/Makassar')
        ->and($d->format('Y-m-d H:i'))->toBe('2024-02-20 12:11');
});

it('reads admin-typed schedule columns as Makassar wall time', function () {
    $d = LegacyRow::of('submission_periods', (object) ['id' => 27, 'open_time' => '2026-04-15 07:30:00'])
        ->localDateTime('open_time');

    expect($d->format('Y-m-d H:i e'))->toBe('2026-04-15 07:30 Asia/Makassar');
});

it('fails loudly on a missing column', function () {
    expect(fn () => LegacyRow::of('t', (object) ['id' => 1])->string('nope'))
        ->toThrow(InvalidLegacyValue::class, 't#1.nope');
});

it('rejects dates that are not an exact calendar date', function (string $value) {
    expect(fn () => LegacyRow::of('t', (object) ['id' => 1, 'd' => $value])->utcDateTime('d'))
        ->toThrow(InvalidLegacyValue::class, 't#1.d: bukan tanggal');
})->with([
    'hari nol' => '2024-05-00 10:00:00',
    'bulan dan hari nol' => '2024-00-00',
    'hari melewati bulan' => '2024-02-30',
    'teks relatif' => 'next monday',
    'jam saja' => '07:30:00',
]);

// B29 f — DATETIME(n) MariaDB dan pemisah ISO `T` dibaca, tetap dengan pemeriksaan balik yang ketat.
it('[B29] reads fractional seconds and a T separator', function (string $value, string $expected) {
    $d = LegacyRow::of('t', (object) ['id' => 1, 'd' => $value])->utcDateTime('d');

    expect($d->format('Y-m-d H:i:s.u'))->toBe($expected);
})->with([
    'pecahan tiga digit' => ['2024-02-20 04:11:55.123', '2024-02-20 12:11:55.123000'],
    'pecahan enam digit' => ['2024-02-20 04:11:55.000001', '2024-02-20 12:11:55.000001'],
    'pemisah T' => ['2024-02-20T04:11:55', '2024-02-20 12:11:55.000000'],
    'pemisah T dan pecahan' => ['2024-02-20T04:11:55.5', '2024-02-20 12:11:55.500000'],
]);

it('[B29] still rejects timestamps outside the MariaDB forms', function (string $value) {
    expect(fn () => LegacyRow::of('t', (object) ['id' => 1, 'd' => $value])->utcDateTime('d'))
        ->toThrow(InvalidLegacyValue::class, 't#1.d: bukan tanggal');
})->with([
    'zona waktu' => '2024-02-20T04:11:55Z',
    'titik tanpa pecahan' => '2024-02-20 04:11:55.',
    'pecahan tujuh digit' => '2024-02-20 04:11:55.1234567',
    'hari melewati bulan dengan T' => '2024-02-30T10:00:00',
    'tanpa detik' => '2024-02-20 04:11',
]);

it('reads a date-only column at midnight', function () {
    $d = LegacyRow::of('t', (object) ['id' => 1, 'd' => '2024-02-20'])->localDateTime('d');

    expect($d->format('Y-m-d H:i:s e'))->toBe('2024-02-20 00:00:00 Asia/Makassar');
});

it('rejects ints with a trailing newline or outside the int range', function (string $value) {
    expect(fn () => LegacyRow::of('t', (object) ['id' => 1, 'x' => $value])->nullableInt('x'))
        ->toThrow(InvalidLegacyValue::class, 't#1.x');
})->with([
    'baris baru' => "7\n",
    'melewati batas atas' => '9223372036854775808',
    'melewati batas bawah' => '-9223372036854775809',
]);

it('reads ints at the edge of the range and with leading zeros', function () {
    $row = LegacyRow::of('t', (object) ['id' => 1, 'max' => '9223372036854775807', 'min' => '-9223372036854775808', 'pad' => '007', 'neg' => '-0']);

    expect($row->int('max'))->toBe(PHP_INT_MAX)
        ->and($row->int('min'))->toBe(PHP_INT_MIN)
        ->and($row->int('pad'))->toBe(7)
        ->and($row->int('neg'))->toBe(0);
});

it('rejects a non-scalar cell without naming its value', function () {
    expect(fn () => LegacyRow::of('t', (object) ['id' => 1, 'x' => ['rahasia']])->nullableString('x'))
        ->toThrow(InvalidLegacyValue::class, 't#1.x: bukan nilai skalar');
});

it('reads a nullable string from ints and nulls', function () {
    $row = LegacyRow::of('t', (object) ['id' => 1, 'n' => 5, 'z' => null]);

    expect($row->nullableString('n'))->toBe('5')
        ->and($row->nullableString('z'))->toBeNull();
});

it('reads booleans from 1/0 in every storage form and rejects other text', function () {
    $row = LegacyRow::of('t', (object) ['id' => 1, 'a' => '1', 'b' => '0', 'c' => 1, 'd' => 0, 'e' => true, 'f' => false, 'g' => 'ya']);

    expect([$row->bool('a'), $row->bool('b'), $row->bool('c'), $row->bool('d'), $row->bool('e'), $row->bool('f')])
        ->toBe([true, false, true, false, true, false])
        ->and(fn () => $row->bool('g'))->toThrow(InvalidLegacyValue::class, 't#1.g: bukan boolean');
});

it('exports the row as scalars in column order', function () {
    $row = LegacyRow::of('t', (object) ['id' => 1, 'b' => 'x', 'a' => null, 'c' => 2]);

    expect($row->toArray())->toBe(['id' => 1, 'b' => 'x', 'a' => null, 'c' => 2]);
});
