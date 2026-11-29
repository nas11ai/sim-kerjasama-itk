<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\PeriodDates;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigratePeriods;
use App\LegacyMigration\Steps\MigrateSubmissions;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Reconciliation\StatusPerPeriod;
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
function statusSubmission(int $id, int $period, int $status, int $sent): array
{
    return [
        'id' => $id, 'submission_period_id' => $period, 'scheme_id' => 1, 'submission_status_id' => $status, 'submission_type_id' => 1,
        'user_profile_id' => 5, 'judul_penelitian' => "Judul {$id}", 'is_submitted' => $sent,
        'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00',
    ];
}

function statusMigrate(?RuleBook $rules = null): MigrationContext
{
    $context = legacyContext(rules: $rules);
    (new MigrateFormsV1)->run($context);
    (new MigratePeriods(PeriodDates::of([])))->run($context);
    (new MigrateSubmissions)->run($context);

    return $context;
}

/**
 * @return list<string>
 */
function statusDifferences(MigrationContext $context): array
{
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');
    app(StatusPerPeriod::class)->run(new VerifyContext(app(LegacySource::class), $report, MigrateReportJson::fromJson($context->report->toJson()), $context->rules));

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
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian']]);
    legacyInsert('submission_statuses', [
        ['id' => 1, 'nama' => 'Menunggu Persetujuan'], ['id' => 2, 'nama' => 'Disetujui'], ['id' => 3, 'nama' => 'Sedang Direvisi'],
        ['id' => 4, 'nama' => 'Ditolak'], ['id' => 5, 'nama' => 'Telah Direvisi'], ['id' => 6, 'nama' => 'Dibatalkan'],
    ]);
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

    legacyInsert('submissions', [
        statusSubmission(10, 16, 1, 1), statusSubmission(11, 16, 1, 0), statusSubmission(12, 16, 2, 0),
        // invalid_value pada dana tidak melewati pengajuannya: tetap dihitung di sisi v1.
        ['total_dana' => 'bukan angka'] + statusSubmission(13, 16, 3, 1),
        statusSubmission(14, 17, 4, 1), statusSubmission(15, 17, 5, 1), statusSubmission(16, 17, 1, 1),
        // Status asing: dilewati laporan migrasi (unknown_status), jadi tidak dihitung di sisi v1.
        statusSubmission(17, 17, 6, 1),
    ]);
    legacyInsert('reviewer_submission_revisions', [['id' => 1, 'submission_id' => 10]]);
    legacyInsert('submission_evaluations', [['id' => 1, 'reviewer_submission_revision_id' => 1]]);
});

it('compares status buckets per period', function () {
    $context = statusMigrate();

    expect(FormSubmission::query()->where('legacy_id', 10)->sole()->status?->key())->toBe('under_review')
        ->and(statusDifferences($context))->toBe([]);

    DB::table('form_submissions')->where('legacy_id', 12)->delete();

    expect(statusDifferences($context))->toBe(['rekonsiliasi-status submission_periods#16: status approved: v1 1, v2 0']);
});

it('reports a submission written under another period on both periods', function () {
    $context = statusMigrate();
    $period16 = app(IdMap::class)->require('submission_periods', 16, 'submission_periods');
    DB::table('form_submissions')->where('legacy_id', 14)->update(['submission_period_id' => $period16]);

    expect(statusDifferences($context))->toBe([
        'rekonsiliasi-status submission_periods#16: status rejected: v1 0, v2 1',
        'rekonsiliasi-status submission_periods#17: status rejected: v1 1, v2 0',
    ]);
});

it('[B37] reads v1 statuses through the fix rules the migration applied', function () {
    // v1 mentah: Disetujui; berkas aturan mengambil status dari scheme_id (1 = Menunggu Persetujuan).
    legacyInsert('submissions', [statusSubmission(31, 16, 2, 1)]);

    $context = statusMigrate(RuleBook::fromArray(['skip' => [], 'fix' => ['submissions' => [31 => ['submission_status_id' => ['from' => 'scheme_id']]]]]));

    expect(statusDifferences($context))->toBe([]);
});
