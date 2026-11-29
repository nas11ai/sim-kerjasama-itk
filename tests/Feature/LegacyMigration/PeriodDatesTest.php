<?php

use App\Enums\DeadlineType;
use App\LegacyMigration\Exceptions\InvalidRule;
use App\LegacyMigration\Exceptions\MissingPeriodDates;
use App\LegacyMigration\PeriodDates;

function periodDatesFilled(): array
{
    return [
        'evaluation' => '2026-12-10 23:59',
        'revision' => '2026-12-20 12:00',
        'output' => '2027-01-31 23:59',
        'monev' => [
            1 => ['submit' => '2026-08-01 08:00', 'evaluation' => '2026-08-15 17:30'],
            2 => ['submit' => '2026-11-01 08:00', 'evaluation' => '2026-11-15 17:30'],
        ],
    ];
}

it('reports every key as missing for a period that is not in the file', function () {
    expect(PeriodDates::of([])->missing(25, 2))->toBe([
        'evaluation', 'revision', 'output',
        'monev.1.submit', 'monev.1.evaluation', 'monev.2.submit', 'monev.2.evaluation',
    ]);
});

it('reports only the keys still null', function () {
    $dates = PeriodDates::of([25 => [
        'evaluation' => '2026-12-10 23:59', 'revision' => null, 'output' => null,
        'monev' => [1 => ['submit' => '2026-08-01 08:00', 'evaluation' => null]],
    ]]);

    expect($dates->missing(25, 2))->toBe(['revision', 'output', 'monev.1.evaluation', 'monev.2.submit', 'monev.2.evaluation']);
});

it('needs no monev keys for a period without cycles', function () {
    $dates = PeriodDates::of([29 => ['evaluation' => '2026-12-10 23:59', 'revision' => '2026-12-11 23:59', 'output' => '2026-12-12 23:59']]);

    expect($dates->missing(29, 0))->toBe([]);
});

it('returns an empty missing list when everything is filled', function () {
    expect(PeriodDates::of([25 => periodDatesFilled()])->missing(25, 2))->toBe([]);
});

it('turns wall-clock strings into app-timezone instants without the submission deadline', function () {
    $dates = PeriodDates::of([25 => periodDatesFilled()])->dates(25, 2);

    expect($dates)->toHaveCount(7)
        ->and($dates[0]['type'])->toBe(DeadlineType::Evaluation)
        ->and($dates[0]['cycle'])->toBeNull()
        ->and($dates[0]['at']->format('Y-m-d H:i'))->toBe('2026-12-10 23:59')
        ->and($dates[0]['at']->getTimezone()->getName())->toBe(config('app.timezone'))
        ->and($dates[1]['type'])->toBe(DeadlineType::Revision)
        ->and($dates[2]['type'])->toBe(DeadlineType::Output)
        ->and($dates[3]['type'])->toBe(DeadlineType::Submit)
        ->and($dates[3]['cycle'])->toBe(1)
        ->and($dates[6]['type'])->toBe(DeadlineType::Evaluation)
        ->and($dates[6]['cycle'])->toBe(2)
        ->and($dates[6]['at']->utc()->format('Y-m-d H:i'))->toBe('2026-11-15 09:30');
});

it('rejects values that are not YYYY-MM-DD HH:MM', function (mixed $value) {
    $entry = periodDatesFilled();
    $entry['evaluation'] = $value;

    expect(fn () => PeriodDates::of([25 => $entry]))
        ->toThrow(InvalidRule::class, 'submission_periods#25.evaluation: harus "YYYY-MM-DD HH:MM"');
})->with(['2026-12-10', '2026-12-10 23:59:00', '10-12-2026 23:59', '2026-02-31 10:00', '2026-12-10 24:00', 20261210, '']);

it('rejects unknown keys and cycles outside 1..10', function (array $entry, string $message) {
    expect(fn () => PeriodDates::of([25 => $entry]))->toThrow(InvalidRule::class, $message);
})->with([
    'unknown key' => [['evaluasi' => null], 'submission_periods#25.evaluasi: kunci tidak dikenal'],
    'unknown monev key' => [['monev' => [1 => ['kirim' => null]]], 'submission_periods#25.monev.1.kirim: kunci tidak dikenal'],
    'cycle zero' => [['monev' => [0 => ['submit' => null, 'evaluation' => null]]], 'submission_periods#25.monev.0: siklus harus 1..10'],
    'cycle eleven' => [['monev' => [11 => ['submit' => null, 'evaluation' => null]]], 'submission_periods#25.monev.11: siklus harus 1..10'],
]);

it('[BR-FE-36] rejects owner dates in an order the v2 readiness check blocks', function (array $change, string $message) {
    $entry = array_replace_recursive(periodDatesFilled(), $change);

    expect(fn () => PeriodDates::of([25 => $entry]))->toThrow(InvalidRule::class, $message);
})->with([
    'revision before evaluation' => [['revision' => '2026-12-09 23:59'], 'submission_periods#25.revision: tidak boleh lebih awal dari evaluation'],
    'monev evaluation before its submit' => [['monev' => [1 => ['evaluation' => '2026-07-31 08:00']]], 'submission_periods#25.monev.1.evaluation: tidak boleh lebih awal dari monev.1.submit'],
    'later cycle submitted first' => [['monev' => [2 => ['submit' => '2026-07-01 08:00']]], 'submission_periods#25.monev.2.submit: tidak boleh lebih awal dari monev.1.submit'],
]);

it('[BR-FE-36] accepts equal dates and compares only the dates that are filled', function () {
    $entry = array_replace_recursive(periodDatesFilled(), [
        'revision' => '2026-12-10 23:59',
        'monev' => [1 => ['submit' => null], 2 => ['submit' => '2026-07-01 08:00', 'evaluation' => '2026-07-01 08:00']],
    ]);

    expect(PeriodDates::of([25 => $entry])->missing(25, 2))->toBe(['monev.1.submit']);
});

it('rejects a non-integer period key', function () {
    expect(fn () => PeriodDates::of(['x' => []]))->toThrow(InvalidRule::class);
});

it('loads the committed file without overrides, so every active period is derived from v1', function () {
    $dates = PeriodDates::fromFile(database_path('legacy/period_dates.php'));

    expect($dates->provided(24))->toBeFalse()
        ->and($dates->provided(29))->toBeFalse();
});

it('counts a period as provided once any owner date is filled', function () {
    $dates = PeriodDates::of([
        24 => ['evaluation' => null, 'revision' => null, 'output' => null],
        25 => ['evaluation' => null, 'revision' => '2027-01-20 12:00', 'output' => null],
    ]);

    expect($dates->provided(24))->toBeFalse()
        ->and($dates->provided(25))->toBeTrue()
        ->and($dates->provided(99))->toBeFalse();
});

it('rejects a missing file', function () {
    expect(fn () => PeriodDates::fromFile(database_path('legacy/tidak-ada.php')))->toThrow(InvalidRule::class);
});

it('lists missing keys per period without any value', function () {
    expect(MissingPeriodDates::for([25 => ['evaluation', 'monev.1.submit'], 27 => ['output']])->getMessage())
        ->toBe('Tanggal periode aktif di database/legacy/period_dates.php belum lengkap (isi semua kunci, atau hapus entrinya supaya diturunkan dari v1): #25 (evaluation, monev.1.submit), #27 (output)');
});
