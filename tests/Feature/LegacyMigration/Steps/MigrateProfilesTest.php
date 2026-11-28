<?php

use App\LegacyMigration\Exceptions\DuplicateNidn;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateOrganizations;
use App\LegacyMigration\Steps\MigrateProfiles;
use App\LegacyMigration\Steps\MigrateUsers;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(OrganizationSeeder::class);
    $this->seed(PermissionSeeder::class);
    legacyFixture('faculties', 'study_programs', 'users', 'user_profiles', 'user_statuses', 'roles', 'submissions', 'submission_members');
    legacyInsert('faculties', [['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis']]);
    legacyInsert('study_programs', [['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika']]);
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('roles', [['id' => 6, 'nama' => 'Dosen']]);
});

/**
 * @param  array<string, scalar|null>  $overrides
 */
function profileOf(int $profileId, int $userId, array $overrides = []): void
{
    legacyInsert('users', [[
        'id' => $userId,
        'email' => "user{$userId}@itk.test",
        'password' => 'x',
        'user_status_id' => 1,
        'role_id' => 6,
        'email_verified_at' => '2025-01-19 13:07:17',
    ]]);
    legacyInsert('user_profiles', [array_merge([
        'id' => $profileId,
        'user_id' => $userId,
        'study_program_id' => 11,
        'nama' => "Dosen {$userId}",
        'created_at' => '2025-01-19 13:07:17',
    ], $overrides)]);
}

function runProfiles(?RuleBook $rules = null): MigrationContext
{
    $context = legacyContext(rules: $rules);
    app(MigrateOrganizations::class)->run($context);
    app(MigrateUsers::class)->run($context);
    app(MigrateProfiles::class)->run($context);

    return $context;
}

it('treats NIDN placeholders as empty, not as duplicates', function () {
    profileOf(10, 1, ['nidn' => '-']);
    profileOf(20, 2, ['nidn' => '']);
    profileOf(30, 3, ['nidn' => '0000000000']);
    runProfiles();

    expect(DB::table('user_profiles')->count())->toBe(3)
        ->and(DB::table('user_profiles')->whereNotNull('nidn')->count())->toBe(0);
});

it('normalizes NIDN values', function () {
    expect(MigrateProfiles::normalizeNidn(' 0012345678 '))->toBe('0012345678')
        ->and(MigrateProfiles::normalizeNidn('-'))->toBeNull()
        ->and(MigrateProfiles::normalizeNidn(null))->toBeNull()
        ->and(MigrateProfiles::normalizeNidn('000'))->toBeNull();
});

it('stops on a real duplicate NIDN naming only the ids', function () {
    profileOf(12, 1, ['nidn' => '0012345678']);
    profileOf(40, 2, ['nidn' => ' 0012345678']);
    profileOf(50, 3, ['nidn' => '0099999999']);

    try {
        runProfiles();
        $this->fail('DuplicateNidn tidak dilempar');
    } catch (DuplicateNidn $e) {
        expect($e->getMessage())->toContain('user_profiles#12, #40')->not->toContain('0012345678');
    }
    expect(DB::table('user_profiles')->count())->toBe(0);
});

it('lets the rule book clear one side of a duplicate', function () {
    profileOf(12, 1, ['nidn' => '0012345678']);
    profileOf(40, 2, ['nidn' => '0012345678']);
    runProfiles(RuleBook::fromArray(['skip' => [], 'fix' => ['user_profiles' => [40 => ['nidn' => null]]]]));

    expect(DB::table('user_profiles')->orderBy('user_id')->pluck('nidn')->all())->toBe(['0012345678', null]);
});

it('maps organization, phone and avatar', function () {
    putLegacy('private/avatar/50/a.jpg', jpgBytes());
    profileOf(10, 1, ['nomor_telepon' => ' 0812 ', 'avatar_file_path' => 'private/avatar/50/a.jpg', 'nidn' => '0012345678']);
    $context = runProfiles();

    $profile = DB::table('user_profiles')->sole();
    expect($profile->organization_id)->toBe($context->ids->require('study_programs', 11, 'organizations'))
        ->and($profile->user_id)->toBe($context->ids->require('users', 1, 'users'))
        ->and($profile->phone)->toBe('0812')
        ->and($profile->photo_path)->toBe('legacy/avatar/50/a.jpg')
        ->and($profile->verification_status)->toBe('active')
        ->and($profile->nidn)->toBe('0012345678')
        ->and($profile->expertise)->toBeNull()
        ->and($profile->rejection_reason)->toBeNull()
        ->and($profile->role_id)->toBeNull()
        ->and($context->ids->require('user_profiles', 10, 'user_profiles'))->toBe($profile->id)
        ->and(array_last(json_decode($context->report->toJson(), true)['counts']))->toMatchArray(['source_table' => 'user_profiles', 'source_rows' => 1, 'target_table' => 'user_profiles', 'target_rows' => 1]);
});

it('stores an empty phone placeholder as null', function () {
    profileOf(10, 1, ['nomor_telepon' => '-']);
    runProfiles();

    expect(DB::table('user_profiles')->value('phone'))->toBeNull();
});

it('leaves the photo empty and reports a rejected avatar', function () {
    putLegacy('private/avatar/50/x.php6', 'bukan gambar');
    profileOf(10, 1, ['avatar_file_path' => 'private/avatar/50/x.php6']);
    $context = runProfiles();

    expect(DB::table('user_profiles')->value('photo_path'))->toBeNull()
        ->and(ids($context->report, FindingCode::RejectedFile))->toBe([10]);
});

it('creates a minimal pending profile for a profileless registrant', function () {
    legacyInsert('users', [['id' => 7, 'email' => 'p@itk.test', 'password' => 'x', 'user_status_id' => null, 'role_id' => null, 'created_at' => '2025-01-19 13:07:17', 'updated_at' => '2025-02-20 01:00:00']]);
    $context = runProfiles();

    $profile = DB::table('user_profiles')->sole();
    expect($profile->user_id)->toBe($context->ids->require('users', 7, 'users'))
        ->and($profile->verification_status)->toBe('pending')
        ->and($profile->nidn)->toBeNull()
        ->and($profile->organization_id)->toBeNull()
        ->and($profile->created_at)->toBe('2025-01-19 21:07:17')
        ->and($profile->updated_at)->toBe('2025-02-20 09:00:00')
        ->and(ids($context->report, FindingCode::UserWithoutProfile))->toBe([7])
        ->and(DB::table('legacy_id_maps')->where('target_table', 'user_profiles')->count())->toBe(0);
});

it('marks a registrant profile pending and a verified one active', function () {
    profileOf(10, 1, ['nama' => 'Terverifikasi']);
    profileOf(20, 2);
    legacyInsert('users', [['id' => 3, 'email' => 'r@itk.test', 'password' => 'x', 'user_status_id' => null]]);
    legacyInsert('user_profiles', [['id' => 30, 'user_id' => 3, 'nama' => 'Pendaftar']]);
    $context = runProfiles();

    $status = static fn (int $legacyUser): string => DB::table('user_profiles')->where('user_id', $context->ids->require('users', $legacyUser, 'users'))->value('verification_status');
    expect($status(1))->toBe('active')->and($status(3))->toBe('pending');
});

it('skips a profile whose user was skipped and gives that user nothing', function () {
    profileOf(10, 1);
    profileOf(20, 2);
    $context = runProfiles(RuleBook::fromArray(['skip' => ['users' => [2 => 'duplikat']], 'fix' => []]));

    expect(DB::table('user_profiles')->count())->toBe(1)
        ->and(ids($context->report, FindingCode::SkippedByRule))->toBe([2, 20]);
});

it('reports a profile whose user is simply not mapped as an orphan reference, not a rule skip', function () {
    profileOf(10, 1);
    legacyInsert('user_profiles', [['id' => 90, 'user_id' => 99, 'nama' => 'Tanpa akun']]);
    $context = runProfiles();

    expect(DB::table('user_profiles')->count())->toBe(1)
        ->and(ids($context->report, FindingCode::OrphanReference))->toBe([90])
        ->and(ids($context->report, FindingCode::SkippedByRule))->toBe([]);
});

it('does not create a minimal profile when the profile itself was skipped by rule', function () {
    profileOf(10, 1);
    $context = runProfiles(RuleBook::fromArray(['skip' => ['user_profiles' => [10 => 'uji']], 'fix' => []]));

    expect(DB::table('user_profiles')->count())->toBe(0)
        ->and(ids($context->report, FindingCode::UserWithoutProfile))->toBe([])
        ->and(ids($context->report, FindingCode::SkippedByRule))->toBe([10]);
});

it('ignores the v0 avatar name left in kedaireka_id but keeps it in the archive', function () {
    profileOf(10, 1, ['kedaireka_id' => 'foto.png']);
    $context = runProfiles();

    expect($context->report->findings())->toBe([])
        ->and(DB::table('legacy_records')->where('source_table', 'user_profiles')->value('payload'))->toContain('foto.png');
});

it('archives user_profiles but not users again', function () {
    profileOf(10, 1);
    runProfiles();

    expect(DB::table('legacy_records')->where('source_table', 'user_profiles')->count())->toBe(1)
        ->and(DB::table('legacy_records')->where('source_table', 'users')->count())->toBe(1);
});
