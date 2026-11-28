<?php

use App\LegacyMigration\Steps\MigrateBudgetComponents;
use App\Models\BudgetComponent;
use Database\Seeders\BudgetComponentSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(BudgetComponentSeeder::class);
    legacyFixture('budget_plan_components');
    legacyInsert('budget_plan_components', [
        ['id' => 1, 'nama' => ' Perjalanan ', 'is_active' => 1, 'created_at' => '2024-01-02 03:04:05', 'updated_at' => '2024-01-02 03:04:05'],
        ['id' => 2, 'nama' => 'Sewa Alat', 'is_active' => 0, 'created_at' => '2024-02-03 04:05:06', 'updated_at' => '2024-03-04 05:06:07'],
    ]);
});

it('reuses the seeded component with the same name', function () {
    $context = legacyContext();
    $before = BudgetComponent::count();
    app(MigrateBudgetComponents::class)->run($context);

    expect($context->ids->require('budget_plan_components', 1, 'budget_components'))->toBe(BudgetComponent::where('name', 'Perjalanan')->sole()->id)
        ->and(BudgetComponent::count())->toBe($before + 1);
});

// Waktu v1 UTC tersimpan sebagai jam dinding Makassar (+8), instan yang sama.
it('creates a new component with the v1 is_active and timestamps', function () {
    $context = legacyContext();
    app(MigrateBudgetComponents::class)->run($context);

    $sewa = BudgetComponent::where('name', 'Sewa Alat')->sole();

    expect($context->ids->require('budget_plan_components', 2, 'budget_components'))->toBe($sewa->id)
        ->and($sewa->is_active)->toBeFalse()
        ->and(DB::table('budget_components')->where('id', $sewa->id)->value('created_at'))->toBe('2024-02-03 12:05:06')
        ->and(DB::table('budget_components')->where('id', $sewa->id)->value('updated_at'))->toBe('2024-03-04 13:06:07')
        ->and($context->report->findings())->toBe([]);
});

it('archives the source table and counts rows', function () {
    $context = legacyContext();
    app(MigrateBudgetComponents::class)->run($context);

    expect(DB::table('legacy_records')->where('source_table', 'budget_plan_components')->count())->toBe(2)
        ->and(json_decode($context->report->toJson(), true)['counts'][0]['target_rows'])->toBe(2);
});
