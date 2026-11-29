<?php

use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\PeriodDates;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateBudgetLines;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigratePeriods;
use App\LegacyMigration\Steps\MigrateSubmissions;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Reconciliation\FundsPerPeriod;
use App\LegacyMigration\Verify\VerifyContext;
use App\Models\FormSubmission;
use App\Models\Scheme;
use App\Models\UserProfile;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/**
 * @return array<string, scalar|null>
 */
function fundsSubmission(int $id, int $period, ?string $total): array
{
    return [
        'id' => $id, 'submission_period_id' => $period, 'scheme_id' => 1, 'submission_status_id' => 1, 'submission_type_id' => 1,
        'user_profile_id' => 5, 'judul_penelitian' => "Judul {$id}", 'total_dana' => $total, 'is_submitted' => 1,
        'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00',
    ];
}

/**
 * @return array<string, scalar|null>
 */
function fundsLine(int $id, int $submission, int $component, string $total): array
{
    return ['id' => $id, 'submission_id' => $submission, 'budget_plan_component_id' => $component, 'item' => "Item {$id}", 'satuan' => 'buah',
        'volume' => '1', 'harga_satuan' => $total, 'total' => $total, 'created_at' => '2024-02-01 03:00:00'];
}

function fundsMigrate(?RuleBook $rules = null): MigrationContext
{
    $context = legacyContext(rules: $rules);
    (new MigrateFormsV1)->run($context);
    (new MigratePeriods(PeriodDates::of([])))->run($context);
    (new MigrateSubmissions)->run($context);
    (new MigrateBudgetLines)->run($context);

    return $context;
}

/**
 * @return list<string> referensi dan detail setiap selisih
 */
function fundsDifferences(MigrationContext $context): array
{
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');
    app(FundsPerPeriod::class)->run(new VerifyContext(app(LegacySource::class), $report, MigrateReportJson::fromJson($context->report->toJson()), $context->rules));

    return array_map(
        static fn (Finding $finding): string => "{$finding->step} {$finding->reference()}: {$finding->detail}",
        $report->findingsOf(FindingCode::UnexplainedDifference),
    );
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-11-28 02:00:00', 'UTC'));
    legacyFixture(
        'submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files',
        'submission_periods', 'submission_categories', 'submission_category_statuses', 'scheme_submission_categories', 'schemes',
        'submission_statuses', 'research_focuses', 'level_of_technology_readinesses', 'reviewer_submission_revisions', 'submission_evaluations',
        'submission_budget_plans', 'budget_plan_outers', 'budget_plan_outer_types',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian']]);
    legacyInsert('submission_statuses', [['id' => 1, 'nama' => 'Menunggu Persetujuan']]);
    legacyInsert('submission_category_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('submission_categories', [['id' => 1, 'submission_category_status_id' => 1, 'nama' => 'Kategori A']]);
    legacyInsert('schemes', [['id' => 1, 'submission_type_id' => 1, 'nama' => 'Skema B']]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 1, 'submission_category_id' => 1]]);
    foreach ([16, 17] as $period) {
        legacyInsert('submission_periods', [[
            'id' => $period, 'submission_category_id' => 1, 'period' => "Lama {$period}", 'open_time' => '2024-01-05 08:00:00',
            'close_time' => '2024-03-01 00:00:00', 'last_progress_time' => '2024-06-30 17:00:00', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00',
        ]]);
    }

    $ids = app(IdMap::class);
    $ids->record('schemes', 1, 'schemes', Scheme::factory()->create()->id);
    $ids->record('user_profiles', 5, 'user_profiles', UserProfile::factory()->create()->id);
    $component = DB::table('budget_components')->insertGetId(['name' => 'Bahan rekonsiliasi', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $ids->record('budget_plan_components', 3, 'budget_components', $component);

    legacyInsert('submissions', [fundsSubmission(10, 16, '15000000.00'), fundsSubmission(11, 16, '5000000'), fundsSubmission(12, 17, 'bukan angka')]);
    legacyInsert('submission_budget_plans', [
        fundsLine(1, 10, 3, '3000'),
        // Komponen 9 tidak dimigrasikan: baris dilewati dengan temuan, tidak dihitung di sisi v1.
        fundsLine(2, 10, 9, '7000'),
        fundsLine(3, 12, 3, '1500.50'),
        fundsLine(4, 12, 3, '2000'),
    ]);
});

it('compares funds per period', function () {
    $context = fundsMigrate();

    expect(fundsDifferences($context))->toBe([]);

    $field = FormV1Structure::forType(1)->fieldIds['total_dana'];
    $submission = FormSubmission::query()->where('legacy_id', 10)->sole();
    DB::table('form_field_responses')->where('form_submission_id', $submission->id)->where('form_field_id', $field)->update(['value' => '14000000']);

    expect(fundsDifferences($context))->toBe(['rekonsiliasi-dana submission_periods#16: total_dana: v1 dikurangi v2 = 1000000']);
});

it('compares budget plan totals per period', function () {
    $context = fundsMigrate();
    $submission = FormSubmission::query()->where('legacy_id', 12)->sole();
    DB::table('budget_line_items')->where('form_submission_id', $submission->id)->update(['total' => 2500]);

    expect(fundsDifferences($context))->toBe(['rekonsiliasi-dana submission_periods#17: submission_budget_plans.total: v1 dikurangi v2 = -500']);
});

it('[B37] reads the v1 side through the fix rules the migration applied', function () {
    $context = fundsMigrate(RuleBook::fromArray(['skip' => [], 'fix' => [
        'submissions' => [11 => ['total_dana' => null]],
        'submission_budget_plans' => [4 => ['total' => ['from' => 'volume']]],
    ]]));

    expect(fundsDifferences($context))->toBe([]);
});
