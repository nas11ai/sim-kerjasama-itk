<?php

use App\Enums\SubmissionKind;
use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\Exceptions\MissingSchemeLimits;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\SchemeLimits;
use App\LegacyMigration\Steps\MigrateSchemeCatalog;
use App\Models\Scheme;
use App\Models\SubmissionType;
use Database\Seeders\TechnologyReadinessLevelSeeder;
use Illuminate\Support\Facades\DB;

/** @return list<int> */
function allowedLevels(int $schemeId): array
{
    return DB::table('scheme_allowed_trls')
        ->join('technology_readiness_levels', 'technology_readiness_levels.id', '=', 'scheme_allowed_trls.trl_id')
        ->where('scheme_allowed_trls.scheme_id', $schemeId)
        ->orderBy('technology_readiness_levels.level')
        ->pluck('technology_readiness_levels.level')
        ->map(static fn (mixed $level): int => (int) $level)
        ->all();
}

function runCatalog(array $limits = [], ?object $context = null): object
{
    $context ??= legacyContext();
    (new MigrateSchemeCatalog(SchemeLimits::of($limits)))->run($context);

    return $context;
}

beforeEach(function () {
    $this->seed(TechnologyReadinessLevelSeeder::class);
    legacyFixture(
        'submission_types', 'scheme_types', 'schemes', 'scheme_level_of_technology_readinesses',
        'level_of_technology_readinesses', 'submissions', 'submission_categories', 'scheme_submission_categories',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => ' Penelitian Kemitraan ', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
    legacyInsert('scheme_types', [['id' => 3, 'nama' => 'Penelitian', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
});

it('migrates an active scheme with owner limits and a V1 code', function () {
    legacyInsert('schemes', [['id' => 51, 'scheme_type_id' => 3, 'submission_type_id' => 1, 'nama' => ' Penelitian Mandiri ', 'is_active' => 1, 'created_at' => '2024-02-03 04:05:06', 'updated_at' => '2024-03-04 05:06:07']]);

    $context = runCatalog([51 => ['max_budget' => 50_000_000, 'max_members' => 4, 'duration_months' => 12]]);

    $scheme = Scheme::findOrFail($context->ids->require('schemes', 51, 'schemes'));
    expect($scheme->code)->toBe('V1-51')
        ->and($scheme->name)->toBe('Penelitian Mandiri')
        ->and($scheme->max_budget)->toBe(50_000_000)
        ->and($scheme->max_members)->toBe(4)
        ->and($scheme->duration_months)->toBe(12)
        ->and($scheme->is_active)->toBeTrue()
        ->and($scheme->rules)->toBeNull()
        ->and($scheme->scheme_type_id)->toBe($context->ids->require('scheme_types', 3, 'scheme_types'))
        ->and($scheme->submission_type_id)->toBe($context->ids->require('submission_types', 1, 'submission_types'))
        ->and(DB::table('schemes')->where('id', $scheme->id)->value('created_at'))->toBe('2024-02-03 12:05:06')
        ->and($context->report->findings())->toBe([]);
});

it('reuses submission and scheme types by name', function () {
    DB::table('scheme_types')->insert(['name' => 'Penelitian', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $existing = (int) DB::table('scheme_types')->where('name', 'Penelitian')->value('id');

    $context = runCatalog();

    expect($context->ids->require('scheme_types', 3, 'scheme_types'))->toBe($existing)
        ->and(DB::table('scheme_types')->where('name', 'Penelitian')->count())->toBe(1)
        ->and(DB::table('submission_types')->where('name', 'Penelitian Kemitraan')->where('is_active', true)->count())->toBe(1);
});

it('[B32] gives each v1 submission type the kind its name starts with and reports an unreadable one', function () {
    legacyInsert('submission_types', [
        ['id' => 2, 'nama' => 'Pengmas Kemitraan 2026'],
        ['id' => 3, 'nama' => 'BIMA'],
        ['id' => 4, 'nama' => 'Riset Pascasarjana'],
    ]);
    DB::table('submission_types')->insert(['name' => 'Pengmas Kemitraan 2026', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

    $context = runCatalog();

    $kind = fn (int $v1): ?SubmissionKind => SubmissionType::findOrFail($context->ids->require('submission_types', $v1, 'submission_types'))->kind;
    expect([$kind(1), $kind(2), $kind(3), $kind(4)])->toBe([SubmissionKind::Research, SubmissionKind::CommunityService, null, SubmissionKind::Research])
        ->and(array_map(static fn ($f) => [$f->sourceTable, $f->sourceId], $context->report->findingsOf(FindingCode::DerivedValue)))->toBe([['submission_types', 3]]);
});

it('keeps null type references null', function () {
    legacyInsert('schemes', [['id' => 52, 'nama' => 'Tanpa Tipe', 'is_active' => 1]]);

    $context = runCatalog([52 => ['max_budget' => 1, 'max_members' => 1, 'duration_months' => 1]]);

    $scheme = Scheme::findOrFail($context->ids->require('schemes', 52, 'schemes'));
    expect($scheme->scheme_type_id)->toBeNull()->and($scheme->submission_type_id)->toBeNull();
});

it('stops listing every active scheme without owner limits or v1 evidence', function () {
    legacyInsert('schemes', [
        ['id' => 7, 'nama' => 'A', 'is_active' => 1],
        ['id' => 10, 'nama' => 'B', 'is_active' => 1],
        ['id' => 11, 'nama' => 'C', 'is_active' => 0],
    ]);

    expect(fn () => (new MigrateSchemeCatalog(SchemeLimits::of([])))->run(legacyContext()))
        ->toThrow(MissingSchemeLimits::class, 'schemes#7, #10');
});

it('derives limits of an active scheme from its submissions and its latest v1 category', function () {
    legacyInsert('schemes', [['id' => 34, 'submission_type_id' => 1, 'nama' => 'RDP', 'is_active' => 1]]);
    legacyInsert('submissions', [
        ['id' => 1, 'scheme_id' => 34, 'total_dana' => '20000000.00', 'jumlah_anggota' => 5],
        ['id' => 2, 'scheme_id' => 34, 'total_dana' => '15000000', 'jumlah_anggota' => 2],
    ]);
    legacyInsert('submission_categories', [
        ['id' => 8, 'nama' => 'Lama', 'jumlah_anggota' => 3],
        ['id' => 15, 'nama' => 'All Skema 2026', 'jumlah_anggota' => 8],
    ]);
    legacyInsert('scheme_submission_categories', [
        ['id' => 1, 'scheme_id' => 34, 'submission_category_id' => 15],
        ['id' => 2, 'scheme_id' => 34, 'submission_category_id' => 8],
    ]);

    $context = runCatalog();

    $scheme = Scheme::findOrFail($context->ids->require('schemes', 34, 'schemes'));
    $findings = $context->report->findingsOf(FindingCode::DerivedValue);
    expect([$scheme->max_budget, $scheme->max_members, $scheme->duration_months])->toBe([20_000_000, 8, 12])
        ->and($scheme->is_active)->toBeTrue()
        ->and(array_map(static fn ($f) => $f->sourceId, $findings))->toBe([34])
        ->and($findings[0]->detail)->toContain('Konfigurasi Skema');
});

it('gives an active scheme without submissions the largest budget of its submission type', function () {
    legacyInsert('submission_types', [['id' => 2, 'nama' => 'Lain', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
    legacyInsert('schemes', [
        ['id' => 40, 'submission_type_id' => 1, 'nama' => 'Lama', 'is_active' => 0],
        ['id' => 41, 'submission_type_id' => 1, 'nama' => 'Baru', 'is_active' => 1],
        ['id' => 42, 'submission_type_id' => 2, 'nama' => 'Jenis lain', 'is_active' => 0],
    ]);
    legacyInsert('submissions', [
        ['id' => 1, 'scheme_id' => 40, 'total_dana' => '30000000', 'jumlah_anggota' => 3],
        ['id' => 2, 'scheme_id' => 42, 'total_dana' => '90000000', 'jumlah_anggota' => 3],
    ]);
    legacyInsert('submission_categories', [['id' => 15, 'nama' => 'K', 'jumlah_anggota' => 6]]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 41, 'submission_category_id' => 15]]);

    $context = runCatalog();

    $scheme = Scheme::findOrFail($context->ids->require('schemes', 41, 'schemes'));
    expect([$scheme->max_budget, $scheme->max_members])->toBe([30_000_000, 6]);
});

it('ignores a v1 category without a member count and falls back to the submissions', function () {
    legacyInsert('schemes', [['id' => 34, 'nama' => 'RDP', 'is_active' => 1]]);
    legacyInsert('submissions', [['id' => 1, 'scheme_id' => 34, 'total_dana' => '20000000', 'jumlah_anggota' => 4]]);
    legacyInsert('submission_categories', [['id' => 15, 'nama' => 'K', 'jumlah_anggota' => 0]]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 34, 'submission_category_id' => 15]]);

    $context = runCatalog();

    expect(Scheme::findOrFail($context->ids->require('schemes', 34, 'schemes'))->max_members)->toBe(4);
});

it('derives limits of an inactive scheme from its v1 submissions and reports it', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'Lama', 'is_active' => 0]]);
    legacyInsert('submissions', [
        ['id' => 1, 'scheme_id' => 20, 'total_dana' => '15000000.00', 'jumlah_anggota' => 2],
        ['id' => 2, 'scheme_id' => 20, 'total_dana' => '20000000', 'jumlah_anggota' => 3],
        ['id' => 3, 'scheme_id' => 21, 'total_dana' => '999999999', 'jumlah_anggota' => 9],
    ]);

    $context = runCatalog();

    $scheme = Scheme::findOrFail($context->ids->require('schemes', 20, 'schemes'));
    expect($scheme->max_budget)->toBe(20_000_000)
        ->and($scheme->max_members)->toBe(3)
        ->and($scheme->duration_months)->toBe(12)
        ->and($scheme->is_active)->toBeFalse()
        ->and(array_map(static fn ($f) => $f->sourceId, $context->report->findingsOf(FindingCode::DerivedValue)))->toBe([20]);
});

it('gives an inactive scheme without submissions the minimum limits', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'Lama', 'is_active' => 0]]);

    $context = runCatalog();

    $scheme = Scheme::findOrFail($context->ids->require('schemes', 20, 'schemes'));
    expect([$scheme->max_budget, $scheme->max_members, $scheme->duration_months])->toBe([1, 1, 12])
        ->and($context->report->findingsOf(FindingCode::DerivedValue))->toHaveCount(1);
});

it('prefers owner limits over derivation for an inactive scheme', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'Lama', 'is_active' => 0]]);

    $context = runCatalog([20 => ['max_budget' => 5, 'max_members' => 2, 'duration_months' => 6]]);

    expect(Scheme::findOrFail($context->ids->require('schemes', 20, 'schemes'))->max_budget)->toBe(5)
        ->and($context->report->findingsOf(FindingCode::DerivedValue))->toBe([]);
});

it('rejects a fractional total_dana', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'Lama', 'is_active' => 0]]);
    legacyInsert('submissions', [['id' => 1, 'scheme_id' => 20, 'total_dana' => '15000000.50', 'jumlah_anggota' => 2]]);

    expect(fn () => runCatalog())->toThrow(InvalidLegacyValue::class, 'submissions#1.total_dana');
});

it('lets a fix rule repair a garbage total_dana and a skip rule drop the row', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'Lama', 'is_active' => 0]]);
    legacyInsert('submissions', [
        ['id' => 1, 'scheme_id' => 20, 'total_dana' => 'sepuluh juta', 'jumlah_anggota' => 2],
        ['id' => 2, 'scheme_id' => 20, 'total_dana' => '5000000', 'jumlah_anggota' => 3],
        ['id' => 3, 'scheme_id' => 20, 'total_dana' => 'rusak', 'jumlah_anggota' => 9],
    ]);

    $context = runCatalog([], legacyContext(rules: RuleBook::fromArray(['skip' => ['submissions' => [3 => 'uji']], 'fix' => ['submissions' => [1 => ['total_dana' => null]]]])));

    $scheme = Scheme::findOrFail($context->ids->require('schemes', 20, 'schemes'));
    expect($scheme->max_budget)->toBe(5_000_000)->and($scheme->max_members)->toBe(3);
});

it('expands v1 TKT ranges into allowed levels', function () {
    legacyInsert('schemes', [
        ['id' => 20, 'nama' => 'A', 'is_active' => 0],
        ['id' => 21, 'nama' => 'B', 'is_active' => 0],
        ['id' => 22, 'nama' => 'C', 'is_active' => 0],
    ]);
    legacyInsert('level_of_technology_readinesses', [
        ['id' => 1, 'nama' => 'x', 'tingkat' => '4-6'],
        ['id' => 2, 'nama' => 'y', 'tingkat' => '-'],
        ['id' => 3, 'nama' => 'z', 'tingkat' => '1-9'],
        ['id' => 4, 'nama' => 'w', 'tingkat' => '1-3'],
    ]);
    legacyInsert('scheme_level_of_technology_readinesses', [
        ['id' => 1, 'scheme_id' => 20, 'level_of_technology_readiness_id' => 1],
        ['id' => 2, 'scheme_id' => 21, 'level_of_technology_readiness_id' => 2],
        ['id' => 3, 'scheme_id' => 22, 'level_of_technology_readiness_id' => 3],
        ['id' => 4, 'scheme_id' => 22, 'level_of_technology_readiness_id' => 4],
    ]);

    $context = runCatalog();

    expect(allowedLevels($context->ids->require('schemes', 20, 'schemes')))->toBe([4, 5, 6])
        ->and(allowedLevels($context->ids->require('schemes', 21, 'schemes')))->toBe([])
        ->and(allowedLevels($context->ids->require('schemes', 22, 'schemes')))->toBe([1, 2, 3, 4, 5, 6, 7, 8, 9])
        ->and($context->report->findingsOf(FindingCode::InvalidValue))->toBe([]);
});

it('reports a TKT range it cannot read', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'A', 'is_active' => 0]]);
    legacyInsert('level_of_technology_readinesses', [
        ['id' => 1, 'nama' => 'x', 'tingkat' => 'x'],
        ['id' => 2, 'nama' => 'y', 'tingkat' => '7-3'],
    ]);
    legacyInsert('scheme_level_of_technology_readinesses', [
        ['id' => 1, 'scheme_id' => 20, 'level_of_technology_readiness_id' => 1],
        ['id' => 2, 'scheme_id' => 20, 'level_of_technology_readiness_id' => 2],
    ]);

    $context = runCatalog();

    expect(array_map(static fn ($f) => [$f->sourceTable, $f->sourceId], $context->report->findingsOf(FindingCode::InvalidValue)))
        ->toBe([['level_of_technology_readinesses', 1], ['level_of_technology_readinesses', 2]])
        ->and(allowedLevels($context->ids->require('schemes', 20, 'schemes')))->toBe([]);
});

it('fails when TKT 1-9 are not seeded', function () {
    DB::table('technology_readiness_levels')->where('level', 5)->delete();

    expect(fn () => runCatalog())->toThrow(MissingReferenceData::class, 'technology_readiness_levels');
});

it('skips a scheme named by the rule book and does not map it', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'A', 'is_active' => 1]]);
    $context = legacyContext();
    $rules = tempnam(sys_get_temp_dir(), 'rules').'.php';
    file_put_contents($rules, '<?php return '.var_export(['skip' => ['schemes' => [20 => 'uji']], 'fix' => []], true).';');
    $context = new MigrationContext($context->source, $context->ids, $context->archive, $context->report, RuleBook::fromFile($rules), $context->files);

    (new MigrateSchemeCatalog(SchemeLimits::of([])))->run($context);

    expect($context->ids->find('schemes', 20, 'schemes'))->toBeNull()
        ->and($context->report->findingsOf(FindingCode::SkippedByRule))->toHaveCount(1);
});

it('archives every source table and counts each pair', function () {
    legacyInsert('schemes', [['id' => 20, 'nama' => 'A', 'is_active' => 0]]);
    legacyInsert('level_of_technology_readinesses', [['id' => 1, 'nama' => 'x', 'tingkat' => '2-3']]);
    legacyInsert('scheme_level_of_technology_readinesses', [['id' => 1, 'scheme_id' => 20, 'level_of_technology_readiness_id' => 1]]);

    $context = runCatalog();

    foreach (['submission_types' => 1, 'scheme_types' => 1, 'schemes' => 1, 'scheme_level_of_technology_readinesses' => 1, 'level_of_technology_readinesses' => 1] as $table => $rows) {
        expect(DB::table('legacy_records')->where('source_table', $table)->count())->toBe($rows);
    }
    $counts = array_map(static fn (array $c): array => [$c['source_table'], $c['target_table'], $c['source_rows'], $c['target_rows']], json_decode($context->report->toJson(), true)['counts']);
    expect($counts)->toContain(['schemes', 'schemes', 1, 1], ['scheme_level_of_technology_readinesses', 'scheme_allowed_trls', 1, 2]);
});
