<?php

use App\Enums\DeadlineType;
use App\LegacyMigration\Exceptions\InvalidRule;
use App\LegacyMigration\Exceptions\MissingPeriodDates;
use App\LegacyMigration\PeriodDates;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigratePeriods;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/** @param array<int, array<string, mixed>> $dates */
function periodsRun(array $dates = [], bool $withForms = true): object
{
    $context = legacyContext();
    if ($withForms) {
        (new MigrateFormsV1)->run($context);
    }
    (new MigratePeriods(PeriodDates::of($dates)))->run($context);

    return $context;
}

/** @return array<string, mixed> */
function periodsRow(int $id, string $name, string $close, string $last, int $category = 1): array
{
    return ['id' => $id, 'submission_category_id' => $category, 'period' => $name, 'open_time' => '2026-01-05 08:00:00',
        'close_time' => $close, 'last_progress_time' => $last, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'];
}

/** @return list<array{string, ?int, string}> */
function periodsDates(int $periodId): array
{
    return DB::table('submission_dates')->where('submission_period_id', $periodId)->orderBy('type')->orderBy('cycle')
        ->get(['type', 'cycle', 'datetime'])->map(static fn (object $row): array => [$row->type, $row->cycle === null ? null : (int) $row->cycle, (string) $row->datetime])->all();
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-11-28 02:00:00', 'UTC'));
    legacyFixture(
        'submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files',
        'submission_periods', 'submission_categories', 'submission_category_statuses', 'scheme_submission_categories', 'schemes',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian'], ['id' => 2, 'nama' => 'Pengabdian']]);
    legacyInsert('monevs', [['id' => 1, 'nama' => 'Monev70'], ['id' => 2, 'nama' => 'Monev 100']]);
    legacyInsert('submission_monevs', [['id' => 1, 'submission_id' => 10, 'monev_id' => 1], ['id' => 2, 'submission_id' => 10, 'monev_id' => 2]]);
    legacyInsert('submissions', [
        ['id' => 10, 'submission_type_id' => 1, 'submission_period_id' => 16, 'created_at' => '2024-01-01 00:00:00'],
    ]);
    legacyInsert('submission_category_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('submission_categories', [['id' => 1, 'submission_category_status_id' => 1, 'nama' => 'Kategori A']]);
    legacyInsert('schemes', [['id' => 1, 'submission_type_id' => 2, 'nama' => 'Skema B']]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 1, 'submission_category_id' => 1]]);
});

it('closes every step of a past period at its last progress time', function () {
    legacyInsert('submission_periods', [periodsRow(16, 'Lama', '2026-03-01 00:00:00', '2026-06-30 17:00:00')]);

    $context = periodsRun();

    expect(periodsDates($context->ids->require('submission_periods', 16, 'submission_periods')))->toBe([
        ['evaluation', 1, '2026-06-30 17:00:00'],
        ['evaluation', 2, '2026-06-30 17:00:00'],
        ['evaluation', null, '2026-06-30 17:00:00'],
        ['output', null, '2026-06-30 17:00:00'],
        ['revision', null, '2026-06-30 17:00:00'],
        ['submit', 1, '2026-06-30 17:00:00'],
        ['submit', 2, '2026-06-30 17:00:00'],
        ['submit', null, '2026-03-01 00:00:00'],
    ]);
});

it('reads active period dates from the owner file', function () {
    legacyInsert('submission_periods', [periodsRow(25, 'Aktif', '2026-12-31 00:00:00', '2027-03-01 00:00:00')]);
    legacyInsert('submissions', [['id' => 12, 'submission_type_id' => 1, 'submission_period_id' => 25, 'created_at' => '2026-02-01 00:00:00']]);

    $context = periodsRun([25 => [
        'evaluation' => '2027-01-10 23:59', 'revision' => '2027-01-20 12:00', 'output' => '2027-03-01 00:00',
        'monev' => [
            1 => ['submit' => '2027-01-01 08:00', 'evaluation' => '2027-01-15 08:00'],
            2 => ['submit' => '2027-02-01 08:00', 'evaluation' => '2027-02-15 08:00'],
        ],
    ]]);

    $periodId = $context->ids->require('submission_periods', 25, 'submission_periods');
    expect(periodsDates($periodId))->toContain(['revision', null, '2027-01-20 12:00:00'], ['submit', null, '2026-12-31 00:00:00'], ['submit', 2, '2027-02-01 08:00:00'])
        ->and(DB::table('submission_dates')->count())->toBe(8);
});

it('[BR-FE-36] rejects owner dates earlier than the submission deadline of an active period', function (array $change, string $message) {
    legacyInsert('submission_periods', [periodsRow(25, 'Aktif', '2026-12-31 00:00:00', '2027-03-01 00:00:00')]);
    legacyInsert('submissions', [['id' => 12, 'submission_type_id' => 1, 'submission_period_id' => 25, 'created_at' => '2026-02-01 00:00:00']]);
    $dates = array_replace_recursive([
        'evaluation' => '2026-12-31 00:00', 'revision' => '2027-01-20 12:00', 'output' => '2027-03-01 00:00',
        'monev' => [1 => ['submit' => '2027-01-01 08:00', 'evaluation' => '2027-01-15 08:00'], 2 => ['submit' => '2027-02-01 08:00', 'evaluation' => '2027-02-15 08:00']],
    ], $change);

    expect(fn () => periodsRun([25 => $dates]))->toThrow(InvalidRule::class, $message)
        ->and(DB::table('submission_periods')->count())->toBe(0);
})->with([
    'evaluation' => [['evaluation' => '2026-12-30 23:59'], 'submission_periods#25.evaluation: tidak boleh lebih awal dari close_time'],
    'first monev report' => [['monev' => [1 => ['submit' => '2026-12-30 08:00', 'evaluation' => '2026-12-30 09:00']]], 'submission_periods#25.monev.1.submit: tidak boleh lebih awal dari close_time'],
]);

it('stops listing every active period whose owner entry is incomplete', function () {
    legacyInsert('submission_periods', [
        periodsRow(24, 'Aktif A', '2026-12-31 00:00:00', '2027-03-01 00:00:00'),
        periodsRow(25, 'Aktif B', '2026-12-31 00:00:00', '2027-03-01 00:00:00'),
        periodsRow(16, 'Lama', '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
    ]);

    try {
        periodsRun([24 => ['evaluation' => '2027-01-10 23:59'], 25 => ['revision' => '2027-01-20 12:00']]);
        $this->fail('MissingPeriodDates tidak dilempar');
    } catch (MissingPeriodDates $e) {
        expect($e->getMessage())->toContain('#24')->toContain('#25')->not->toContain('#16');
    }
    expect(DB::table('submission_periods')->count())->toBe(0);
});

it('keeps every step of an active period without owner dates open until its v1 end and reports it', function () {
    legacyInsert('submission_periods', [periodsRow(25, 'Aktif', '2026-04-14 12:00:00', '2026-12-31 23:58:00')]);
    legacyInsert('submissions', [['id' => 12, 'submission_type_id' => 1, 'submission_period_id' => 25, 'created_at' => '2026-02-01 00:00:00']]);

    $context = periodsRun([25 => ['evaluation' => null, 'revision' => null, 'output' => null]]);

    expect(periodsDates($context->ids->require('submission_periods', 25, 'submission_periods')))->toBe([
        ['evaluation', 1, '2026-12-31 23:58:00'],
        ['evaluation', 2, '2026-12-31 23:58:00'],
        ['evaluation', null, '2026-12-31 23:58:00'],
        ['output', null, '2026-12-31 23:58:00'],
        ['revision', null, '2026-12-31 23:58:00'],
        ['submit', 1, '2026-12-31 23:58:00'],
        ['submit', 2, '2026-12-31 23:58:00'],
        ['submit', null, '2026-04-14 12:00:00'],
    ]);
    $findings = $context->report->findingsOf(FindingCode::DerivedValue);
    expect(array_map(static fn ($f) => [$f->sourceTable, $f->sourceId], $findings))->toBe([['submission_periods', 25]])
        ->and($findings[0]->detail)->toContain('Perpanjang Periode');
});

// v1 membuka laporan monev dan unggah luaran tanpa tenggat untuk periode ber-can_update_luaran (data v1: luaran dan
// monev periode 2024 dan 2025 masuk berbulan-bulan sesudah akhir periode). Evaluasi proposal dan revisi tidak.
it('keeps monev and output open for a v1 period that still accepts outputs, also after its end', function (string $last) {
    legacyInsert('submission_periods', [['can_update_luaran' => 1] + periodsRow(16, 'Luaran terbuka', '2026-03-01 00:00:00', $last)]);

    $context = periodsRun();

    $open = '2027-12-31 23:59:00';
    expect(periodsDates($context->ids->require('submission_periods', 16, 'submission_periods')))->toBe([
        ['evaluation', 1, $open],
        ['evaluation', 2, $open],
        ['evaluation', null, $last],
        ['output', null, $open],
        ['revision', null, $last],
        ['submit', 1, $open],
        ['submit', 2, $open],
        ['submit', null, '2026-03-01 00:00:00'],
    ]);
    $details = array_map(static fn ($f) => $f->detail, $context->report->findingsOf(FindingCode::DerivedValue));
    expect(array_values(array_filter($details, static fn (string $d): bool => str_contains($d, 'can_update_luaran'))))->toHaveCount(1)
        ->and(implode(' ', $details))->toContain('2027-12-31 23:59');
})->with(['sudah berakhir' => ['2026-06-30 17:00:00'], 'masih aktif' => ['2026-12-31 23:58:00']]);

it('treats a period ending at 23:59 Makassar today as active', function (string $utcNow) {
    legacyInsert('submission_periods', [periodsRow(24, 'Hari ini', '2026-11-01 00:00:00', '2026-11-28 23:59:00')]);
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));

    $context = periodsRun();

    expect($context->report->findingsOf(FindingCode::DerivedValue))->toHaveCount(1);
})->with(['2026-11-28 15:58:00', '2026-11-28 00:00:00']);

it('treats a period that ended at 23:59 Makassar as closed one minute later', function () {
    legacyInsert('submission_periods', [periodsRow(24, 'Kemarin', '2026-11-01 00:00:00', '2026-11-28 23:59:00')]);
    $this->travelTo(CarbonImmutable::parse('2026-11-28 16:00:00', 'UTC'));

    $context = periodsRun();

    // Jenis Pengabdian tanpa monev: empat tenggat tunggal.
    expect(DB::table('submission_dates')->count())->toBe(4)
        ->and($context->report->findingsOf(FindingCode::DerivedValue))->toBe([]);
});

it('links the phases of its scheme types and of its submissions', function () {
    legacyInsert('submission_periods', [periodsRow(16, 'Lama', '2026-03-01 00:00:00', '2026-06-30 17:00:00')]);

    $context = periodsRun();

    $periodId = $context->ids->require('submission_periods', 16, 'submission_periods');
    $phases = DB::table('submission_period_phases')->where('submission_period_id', $periodId)->pluck('form_phase_id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
    $expected = [$context->ids->require('submission_types', 1, 'form_phases'), $context->ids->require('submission_types', 2, 'form_phases')];
    sort($expected);
    expect($phases)->toBe($expected);
});

it('pins every linked phase to version 1 at the opening time', function () {
    legacyInsert('submission_periods', [periodsRow(16, 'Lama', '2026-03-01 00:00:00', '2026-06-30 17:00:00')]);

    periodsRun();

    $pins = DB::table('phase_version_pins')->get();
    expect($pins)->toHaveCount(2);
    foreach ($pins as $pin) {
        expect(DB::table('form_phase_versions')->where('id', $pin->form_phase_version_id)->value('number'))->toBe(1)
            ->and($pin->pinned_at)->toBe('2026-01-05 08:00:00');
    }
});

it('suffixes duplicate period names and reports them', function () {
    legacyInsert('submission_periods', [
        periodsRow(16, '2025 - Batch 1 ', '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
        periodsRow(18, '2025 - Batch 1', '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
        periodsRow(19, 'Unik', '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
    ]);

    $context = periodsRun();

    expect(DB::table('submission_periods')->orderBy('name')->pluck('name')->all())->toBe(['2025 - Batch 1 (v1 #16)', '2025 - Batch 1 (v1 #18)', 'Unik'])
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([16, 18])
        ->and(DB::table('submission_periods')->where('name', 'Unik')->value('created_at'))->toBe('2026-01-05 08:00:00');
});

it('cuts a long period name so that the name and its duplicate suffix fit the column', function () {
    $long = str_repeat('é', 200);
    legacyInsert('submission_periods', [
        periodsRow(16, $long, '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
        periodsRow(18, $long, '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
        periodsRow(19, str_repeat('ü', 192), '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
    ]);

    $context = periodsRun();

    $names = DB::table('submission_periods')->orderBy('id')->pluck('name')->all();
    $cut = array_values(array_filter($context->report->findingsOf(FindingCode::InvalidValue), static fn ($finding): bool => $finding->detail === 'name dipotong ke 191 karakter'));
    expect($names)->toBe([str_repeat('é', 182).' (v1 #16)', str_repeat('é', 182).' (v1 #18)', str_repeat('ü', 191)])
        ->and(array_map(static fn ($finding): ?int => $finding->sourceId, $cut))->toBe([16, 18, 19]);
});

it('[B31-c] suffixes period names that collide after truncation', function () {
    $prefix = str_repeat('a', 191);
    legacyInsert('submission_periods', [
        periodsRow(16, $prefix.'XXXXXXXXX', '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
        periodsRow(18, $prefix.'YYYYYYYYY', '2026-03-01 00:00:00', '2026-06-30 17:00:00'),
    ]);

    $context = periodsRun();

    expect(DB::table('submission_periods')->orderBy('id')->pluck('name')->all())->toBe([str_repeat('a', 182).' (v1 #16)', str_repeat('a', 182).' (v1 #18)'])
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([16, 18]);
});

it('reports a linked type that has no migrated phase instead of failing', function () {
    legacyInsert('submission_periods', [periodsRow(16, 'Lama', '2026-03-01 00:00:00', '2026-06-30 17:00:00')]);
    legacyInsert('submissions', [['id' => 11, 'submission_type_id' => 9, 'submission_period_id' => 16, 'created_at' => '2024-01-01 00:00:00']]);

    $context = periodsRun();

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([16])
        ->and(DB::table('submission_period_phases')->count())->toBe(2);
});

it('archives the period tables and counts rows', function () {
    legacyInsert('submission_periods', [periodsRow(16, 'Lama', '2026-03-01 00:00:00', '2026-06-30 17:00:00')]);

    $context = periodsRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('submission_periods'), $count('submission_categories'), $count('submission_category_statuses'), $count('scheme_submission_categories')])->toBe([1, 1, 1, 1])
        ->and($context->report->toJson())->toContain('"submission_periods"')
        ->and(DeadlineType::Submit->value)->toBe('submit');
});
