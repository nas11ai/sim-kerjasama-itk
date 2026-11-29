<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateBudgetLines;
use App\Models\FormSubmission;
use Illuminate\Support\Facades\DB;

function budgetLineFixture(): FormSubmission
{
    legacyFixture('submissions', 'submission_budget_plans', 'budget_plan_outers', 'budget_plan_outer_types');
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 1]]);
    $submission = FormSubmission::factory()->create();
    $component = DB::table('budget_components')->insertGetId(['name' => 'Bahan RAB test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    app(IdMap::class)->record('submissions', 10, 'form_submissions', $submission->id);
    app(IdMap::class)->record('budget_plan_components', 3, 'budget_components', $component);

    return $submission;
}

/** @param  array<string, scalar|null>  $overrides */
function budgetLineRow(int $id, array $overrides = []): array
{
    return array_merge(['id' => $id, 'submission_id' => 10, 'budget_plan_component_id' => 3, 'item' => "Item {$id}", 'satuan' => 'buah',
        'volume' => '2', 'harga_satuan' => '1500', 'total' => '3000', 'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00'], $overrides);
}

function budgetLineRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateBudgetLines)->run($context);

    return $context;
}

it('writes budget lines as they are, including volume zero', function () {
    $submission = budgetLineFixture();
    legacyInsert('submission_budget_plans', [budgetLineRow(1), budgetLineRow(2, ['volume' => '0', 'total' => '0'])]);

    $context = budgetLineRun();

    $rows = DB::table('budget_line_items')->where('form_submission_id', $submission->id)->orderBy('item_name')->get();
    expect($rows->pluck('item_name')->all())->toBe(['Item 1', 'Item 2'])
        ->and([$rows[0]->unit, $rows[0]->volume, $rows[0]->unit_price, $rows[0]->total])->toBe(['buah', 2, 1500, 3000])
        ->and($rows[1]->volume)->toBe(0)
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([]);
});

it('reports a total that differs from volume times price but still writes the line', function () {
    budgetLineFixture();
    legacyInsert('submission_budget_plans', [budgetLineRow(1, ['total' => '2999'])]);

    $context = budgetLineRun();

    expect(ids($context->report, FindingCode::InvalidValue))->toBe([1])
        ->and(DB::table('budget_line_items')->where('total', 2999)->count())->toBe(1);
});

it('reports lines with an unmapped component or an unmigrated submission', function () {
    budgetLineFixture();
    legacyInsert('submission_budget_plans', [budgetLineRow(1, ['budget_plan_component_id' => 99]), budgetLineRow(2, ['submission_id' => 11]), budgetLineRow(3)]);

    $context = budgetLineRun();

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([1, 2])
        ->and(DB::table('budget_line_items')->count())->toBe(1);
});

it('reports unparsable money instead of writing it', function () {
    budgetLineFixture();
    legacyInsert('submission_budget_plans', [budgetLineRow(1, ['harga_satuan' => '10.5']), budgetLineRow(2)]);

    $context = budgetLineRun();

    expect(ids($context->report, FindingCode::InvalidValue))->toBe([1])
        ->and(DB::table('budget_line_items')->count())->toBe(1);
});

it('archives its tables once, reports attachments, never archives components, and counts rows', function () {
    budgetLineFixture();
    legacyInsert('submission_budget_plans', [budgetLineRow(1)]);
    legacyInsert('budget_plan_outer_types', [['id' => 1, 'nama' => 'Nota']]);
    legacyInsert('budget_plan_outers', [['id' => 5, 'budget_plan_outer_type_id' => 1, 'submission_budget_plan_id' => 1, 'keterangan' => 'x', 'file_path' => 'a.pdf']]);

    $context = budgetLineRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('submission_budget_plans'), $count('budget_plan_outers'), $count('budget_plan_outer_types'), $count('budget_plan_components')])->toBe([1, 1, 1, 0])
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([5])
        ->and($context->report->toJson())->toContain('"rab"')->toContain('"budget_line_items"');
});

it('cuts an item or unit longer than the v2 column and reports it, keeping the full row in the archive', function () {
    budgetLineFixture();
    $long = str_repeat('a', 238);
    legacyInsert('submission_budget_plans', [budgetLineRow(1, ['item' => $long, 'satuan' => str_repeat('é', 192)]), budgetLineRow(2)]);

    $context = budgetLineRun();

    $line = DB::table('budget_line_items')->where('item_name', 'like', 'aaa%')->sole();
    $archived = DB::table('legacy_records')->where('source_table', 'submission_budget_plans')->where('source_id', 1)->value('payload');
    $details = array_map(static fn ($finding): string => $finding->detail, $context->report->findingsOf(FindingCode::InvalidValue));
    expect(mb_strlen($line->item_name))->toBe(191)
        ->and($line->unit)->toBe(str_repeat('é', 191))
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([1, 1])
        ->and($details)->toBe(['item_name dipotong ke 191 karakter', 'unit dipotong ke 191 karakter'])
        ->and($archived)->toContain($long);
});

it('[B37] maps every written line, also one with a reported total, and no skipped line', function () {
    budgetLineFixture();
    legacyInsert('submission_budget_plans', [
        budgetLineRow(1),
        budgetLineRow(2, ['total' => '2999']),
        budgetLineRow(3, ['harga_satuan' => '1500.50']),
        budgetLineRow(4, ['submission_id' => 11]),
    ]);

    budgetLineRun();

    $mapped = DB::table('legacy_id_maps')->where('source_table', 'submission_budget_plans')->where('target_table', 'budget_line_items')
        ->orderBy('source_id')->pluck('target_id', 'source_id')->all();
    expect(array_keys($mapped))->toBe([1, 2])
        ->and(DB::table('budget_line_items')->whereIn('id', $mapped)->orderBy('id')->pluck('item_name')->all())->toBe(['Item 1', 'Item 2'])
        ->and(DB::table('budget_line_items')->where('id', $mapped[2])->value('total'))->toBe(2999);
});

it('[B37] leaves the id sequence ahead of the reserved ids', function () {
    $submission = budgetLineFixture();
    legacyInsert('submission_budget_plans', [budgetLineRow(1)]);

    budgetLineRun();

    $next = DB::table('budget_line_items')->insertGetId(['form_submission_id' => $submission->id, 'budget_component_id' => DB::table('budget_components')->value('id'),
        'item_name' => 'Baru', 'unit' => 'buah', 'volume' => 1, 'unit_price' => 1, 'total' => 1, 'created_at' => now(), 'updated_at' => now()]);
    expect($next)->toBeGreaterThan(DB::table('legacy_id_maps')->where('source_table', 'submission_budget_plans')->max('target_id'));
});
