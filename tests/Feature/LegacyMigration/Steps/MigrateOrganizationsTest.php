<?php

use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateOrganizations;
use App\Models\Organization;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;

function reportCounts(MigrationReport $report): array
{
    $decoded = json_decode($report->toJson(), true);

    return array_map(static fn (array $c): array => [$c['source_table'], $c['source_rows'], $c['target_table'], $c['target_rows']], $decoded['counts']);
}

beforeEach(function () {
    $this->seed(OrganizationSeeder::class);
    legacyFixture('faculties', 'study_programs');
    legacyInsert('faculties', [
        ['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis'],
        ['id' => 6, 'nama' => 'ITK'],
    ]);
    legacyInsert('study_programs', [
        ['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika'],
        ['id' => 23, 'faculty_id' => 6, 'nama' => 'ITK'],
        ['id' => 26, 'faculty_id' => 2, 'nama' => 'Magister Manajemen Teknologi'],
    ]);
});

it('maps v1 jurusan and prodi onto the seeded tree', function () {
    $context = legacyContext();
    app(MigrateOrganizations::class)->run($context);

    $informatika = Organization::where(['type' => 'study_program', 'name' => 'Informatika'])->sole();
    $institution = Organization::where('type', 'institution')->sole();
    $jurusan = Organization::where(['type' => 'department', 'name' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis'])->sole();

    expect($context->ids->require('study_programs', 11, 'organizations'))->toBe($informatika->id)
        ->and($context->ids->require('study_programs', 23, 'organizations'))->toBe($institution->id)
        ->and($context->ids->require('faculties', 6, 'organizations'))->toBe($institution->id)
        ->and($context->ids->require('faculties', 2, 'organizations'))->toBe($jurusan->id)
        ->and(Organization::where('type', 'study_program')->where('name', 'Informatika')->count())->toBe(1);
});

it('creates an unmatched prodi under its mapped jurusan and reports it', function () {
    $context = legacyContext();
    app(MigrateOrganizations::class)->run($context);

    $mmt = Organization::where('name', 'Magister Manajemen Teknologi')->sole();

    expect($mmt->parent?->name)->toBe('Jurusan Teknik Elektro, Informatika, dan Bisnis')
        ->and($mmt->type)->toBe('study_program')
        ->and($mmt->is_active)->toBeTrue()
        ->and($mmt->metadata)->toBe(['legacy' => ['study_program_id' => 26]])
        ->and($context->ids->require('study_programs', 26, 'organizations'))->toBe($mmt->id)
        ->and(ids($context->report, FindingCode::CreatedReference))->toBe([26]);
});

it('creates an unmatched jurusan under the institution and reports it', function () {
    legacyInsert('faculties', [['id' => 9, 'nama' => 'Jurusan Baru']]);
    $context = legacyContext();
    app(MigrateOrganizations::class)->run($context);

    $baru = Organization::where('name', 'Jurusan Baru')->sole();

    expect($baru->type)->toBe('department')
        ->and($baru->parent_id)->toBe(Organization::where('type', 'institution')->sole()->id)
        ->and($baru->metadata)->toBe(['legacy' => ['faculty_id' => 9]])
        ->and(ids($context->report, FindingCode::CreatedReference))->toBe([9, 26]);
});

it('stops when the reference seeder has not run', function () {
    Organization::query()->delete();

    expect(fn () => app(MigrateOrganizations::class)->run(legacyContext()))->toThrow(MissingReferenceData::class);
});

it('archives both source tables and counts rows per table pair', function () {
    $context = legacyContext();
    app(MigrateOrganizations::class)->run($context);

    expect(DB::table('legacy_records')->where('source_table', 'faculties')->count())->toBe(2)
        ->and(DB::table('legacy_records')->where('source_table', 'study_programs')->count())->toBe(3);

    expect(reportCounts($context->report))->toBe([['faculties', 2, 'organizations', 2], ['study_programs', 3, 'organizations', 3]]);
});

it('skips rows by rule and reports the reason', function () {
    $rules = tempnam(sys_get_temp_dir(), 'rules');
    file_put_contents($rules, "<?php return ['skip' => ['study_programs' => [26 => 'duplikat']], 'fix' => []];");
    $report = new MigrationReport;
    $base = legacyContext($report);
    $context = new MigrationContext($base->source, $base->ids, $base->archive, $report, RuleBook::fromFile($rules), $base->files);
    unlink($rules);

    app(MigrateOrganizations::class)->run($context);

    expect($context->ids->find('study_programs', 26, 'organizations'))->toBeNull()
        ->and(Organization::where('name', 'Magister Manajemen Teknologi')->exists())->toBeFalse()
        ->and($report->findingsOf(FindingCode::SkippedByRule)[0]->detail)->toBe('duplikat');
});
