<?php

use App\Actions\Identity\AppointReviewer;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateOrganizations;
use App\LegacyMigration\Steps\MigrateProfiles;
use App\LegacyMigration\Steps\MigrateReviewers;
use App\LegacyMigration\Steps\MigrateUsers;
use App\Models\Reviewer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(OrganizationSeeder::class);
    $this->seed(PermissionSeeder::class);
    legacyFixture('faculties', 'study_programs', 'users', 'user_profiles', 'user_statuses', 'roles', 'submissions', 'submission_members', 'reviewers', 'reviewer_statuses', 'reviewer_roles');
    legacyInsert('faculties', [['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis']]);
    legacyInsert('study_programs', [['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika']]);
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('roles', [['id' => 6, 'nama' => 'Dosen']]);
    legacyInsert('reviewer_statuses', [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Tidak Aktif']]);
    $this->travelTo(CarbonImmutable::parse('2026-11-28 09:00:00', 'Asia/Makassar'));
});

function reviewerPerson(int $profileId, int $userId): void
{
    legacyInsert('users', [['id' => $userId, 'email' => "user{$userId}@itk.test", 'password' => 'x', 'user_status_id' => 1, 'role_id' => 6, 'email_verified_at' => '2025-01-19 13:07:17']]);
    legacyInsert('user_profiles', [['id' => $profileId, 'user_id' => $userId, 'study_program_id' => 11, 'nama' => "Dosen {$userId}", 'created_at' => '2025-01-19 13:07:17']]);
}

/**
 * @param  array<string, scalar|null>  $overrides
 */
function reviewerRow(int $id, int $profileId, string $year, int $statusId, array $overrides = []): void
{
    legacyInsert('reviewers', [array_merge([
        'id' => $id,
        'user_profile_id' => $profileId,
        'reviewer_status_id' => $statusId,
        'tahun' => $year,
        'created_at' => '2023-02-03 04:00:00',
        'updated_at' => '2023-02-03 04:00:00',
    ], $overrides)]);
}

function runReviewers(?RuleBook $rules = null): MigrationContext
{
    $context = legacyContext(rules: $rules);
    app(MigrateOrganizations::class)->run($context);
    app(MigrateUsers::class)->run($context);
    app(MigrateProfiles::class)->run($context);
    app(MigrateReviewers::class)->run($context);

    return $context;
}

it('archives the v1 reviewer_roles table, which has no v2 counterpart', function () {
    legacyInsert('reviewer_roles', [['id' => 1, 'nama' => 'Reviewer Dokumen'], ['id' => 2, 'nama' => 'Reviewer PPK']]);
    reviewerPerson(50, 1);
    reviewerRow(1, 50, '2023', 1);
    runReviewers();

    expect(DB::table('legacy_records')->where('source_table', 'reviewer_roles')->count())->toBe(2);
});

it('merges yearly v1 rows into one reviewer per person', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, '2023', 2, ['created_at' => '2023-02-03 04:00:00', 'updated_at' => '2023-12-01 04:00:00']);
    reviewerRow(2, 50, '2026', 1, ['created_at' => '2026-01-05 04:00:00', 'updated_at' => '2026-01-06 04:00:00']);
    $context = runReviewers();

    $reviewer = Reviewer::sole();
    expect(Reviewer::count())->toBe(1)
        ->and($reviewer->start_date?->toDateString())->toBe('2023-01-01')
        ->and($reviewer->end_date?->toDateString())->toBe('2026-12-31')
        ->and($reviewer->reviewer_type)->toBe(AppointReviewer::TYPE_INTERNAL)
        ->and($reviewer->user_id)->toBe($context->ids->require('users', 1, 'users'))
        ->and(DB::table('reviewers')->value('created_at'))->toStartWith('2023-02-03 12:00:00')
        ->and(DB::table('reviewers')->value('updated_at'))->toStartWith('2026-01-06 12:00:00')
        ->and($context->ids->require('reviewers', 1, 'reviewers'))->toBe($reviewer->id)
        ->and($context->ids->require('reviewers', 2, 'reviewers'))->toBe($reviewer->id)
        ->and(User::sole()->hasRole(AppointReviewer::ROLES[AppointReviewer::TYPE_INTERNAL]))->toBeTrue()
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([])
        ->and(array_last(json_decode($context->report->toJson(), true)['counts']))->toMatchArray(['source_table' => 'reviewers', 'source_rows' => 2, 'target_table' => 'reviewers', 'target_rows' => 1]);
});

it('keeps separate people as separate reviewers', function () {
    reviewerPerson(50, 1);
    reviewerPerson(51, 2);
    reviewerRow(1, 50, '2026', 1);
    reviewerRow(2, 51, '2026', 1);
    runReviewers();

    expect(Reviewer::count())->toBe(2);
});

it('ends a never-active tenure at its last change and reports it', function () {
    reviewerPerson(50, 1);
    reviewerRow(4, 50, '2026', 2, ['updated_at' => '2026-03-01 02:00:00']);
    reviewerRow(3, 50, '2026', 2, ['updated_at' => '2026-02-01 02:00:00']);
    $context = runReviewers();

    expect(Reviewer::sole()->start_date?->toDateString())->toBe('2026-01-01')
        ->and(Reviewer::sole()->end_date?->toDateString())->toBe('2026-03-01')
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([3]);
});

it('uses the Makassar date of the last change', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, '2026', 2, ['updated_at' => '2026-03-01 17:00:00']);
    runReviewers();

    expect(Reviewer::sole()->end_date?->toDateString())->toBe('2026-03-02');
});

it('keeps a never-active past tenure inside its year', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, '2021', 2, ['updated_at' => '2025-06-01 02:00:00']);
    runReviewers();

    expect(Reviewer::sole()->end_date?->toDateString())->toBe('2021-12-31');
});

it('never ends a tenure before it starts', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, '2026', 2, ['updated_at' => '2025-06-01 02:00:00']);
    runReviewers();

    expect(Reviewer::sole()->end_date?->toDateString())->toBe('2026-01-01');
});

it('is assignable today only when active this year', function () {
    reviewerPerson(50, 1);
    reviewerPerson(51, 2);
    reviewerRow(1, 50, '2026', 1);
    reviewerRow(2, 51, '2024', 1);
    $context = runReviewers();

    $current = Reviewer::findOrFail($context->ids->require('reviewers', 1, 'reviewers'));
    $past = Reviewer::findOrFail($context->ids->require('reviewers', 2, 'reviewers'));
    expect($current->isWithinTenure())->toBeTrue()
        ->and($past->isWithinTenure())->toBeFalse();
});

it('reports an unreadable year and leaves it out of the tenure', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, 'x', 1);
    reviewerRow(2, 50, '2025', 1);
    $context = runReviewers();

    expect(ids($context->report, FindingCode::InvalidValue))->toBe([1])
        ->and(Reviewer::sole()->start_date?->toDateString())->toBe('2025-01-01')
        ->and(Reviewer::sole()->end_date?->toDateString())->toBe('2025-12-31')
        ->and($context->ids->require('reviewers', 1, 'reviewers'))->toBe(Reviewer::sole()->id);
});

it('derives the tenure from row timestamps when no year is readable', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, 'x', 1, ['created_at' => '2024-05-05 02:00:00', 'updated_at' => '2024-09-09 02:00:00']);
    $context = runReviewers();

    expect(Reviewer::sole()->start_date?->toDateString())->toBe('2024-05-05')
        ->and(Reviewer::sole()->end_date?->toDateString())->toBe('2024-09-09')
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([1]);
});

it('skips rows by rule and reports an unmapped profile', function () {
    reviewerPerson(50, 1);
    reviewerPerson(51, 2);
    reviewerRow(1, 50, '2025', 1);
    reviewerRow(2, 50, '2026', 1);
    reviewerRow(3, 51, '2026', 1);
    $rules = RuleBook::fromArray(['skip' => ['user_profiles' => [51 => 'uji'], 'reviewers' => [2 => 'uji']], 'fix' => []]);
    $context = runReviewers($rules);

    expect(Reviewer::sole()->end_date?->toDateString())->toBe('2025-12-31')
        ->and(ids($context->report, FindingCode::SkippedByRule))->toContain(2)
        ->and(ids($context->report, FindingCode::OrphanReference))->toBe([3])
        ->and($context->ids->find('reviewers', 2, 'reviewers'))->toBeNull()
        ->and($context->ids->find('reviewers', 3, 'reviewers'))->toBeNull();
});

it('archives reviewers and reviewer_statuses', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, '2026', 1);
    runReviewers();

    expect(DB::table('legacy_records')->where('source_table', 'reviewers')->count())->toBe(1)
        ->and(DB::table('legacy_records')->where('source_table', 'reviewer_statuses')->count())->toBe(2);
});

it('does not insert a reviewer whose tenure cannot be derived', function () {
    reviewerPerson(50, 1);
    reviewerRow(7, 50, 'x', 1, ['created_at' => null, 'updated_at' => '2024-09-09 02:00:00']);
    reviewerRow(6, 50, 'y', 1, ['created_at' => null, 'updated_at' => null]);
    $context = runReviewers();

    $invalid = array_map(static fn ($finding) => [$finding->sourceId, $finding->detail], $context->report->findingsOf(FindingCode::InvalidValue));
    expect(Reviewer::count())->toBe(0)
        ->and($invalid)->toBe([[6, 'tahun tidak sah'], [7, 'tahun tidak sah'], [6, 'masa tugas tidak dapat diturunkan']])
        ->and($context->ids->find('reviewers', 6, 'reviewers'))->toBeNull()
        ->and($context->ids->find('reviewers', 7, 'reviewers'))->toBeNull()
        ->and(array_last(json_decode($context->report->toJson(), true)['counts']))->toMatchArray(['source_rows' => 2, 'target_rows' => 0]);
});

it('closes the tenure at its start when no end can be derived', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, 'x', 1, ['created_at' => '2024-05-05 02:00:00', 'updated_at' => null]);
    runReviewers();

    expect(Reviewer::sole()->start_date?->toDateString())->toBe('2024-05-05')
        ->and(Reviewer::sole()->end_date?->toDateString())->toBe('2024-05-05');
});

it('treats a sole Aktif row with an invalid year as never active', function () {
    reviewerPerson(50, 1);
    reviewerRow(1, 50, 'x', 1, ['created_at' => '2024-05-05 02:00:00', 'updated_at' => '2024-09-09 02:00:00']);
    $context = runReviewers();

    expect(ids($context->report, FindingCode::InvalidValue))->toBe([1])
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([1]);
});
