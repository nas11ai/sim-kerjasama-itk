<?php

use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Report\FindingCode;
use Illuminate\Support\Facades\Storage;

it('runs every check against the source', function () {
    legacyFixture('users', 'user_profiles', 'roles', 'submissions', 'submission_statuses');
    legacyInsert('users', [['id' => 1, 'email' => 'x']]);

    $report = app(DataProfiler::class)->run();

    expect(ids($report, FindingCode::InvalidEmail))->toBe([1])
        ->and(ids($report, FindingCode::UserWithoutProfile))->toBe([1]);
});

it('reports a dirty cell as invalid_value and keeps checking', function () {
    legacyFixture('users', 'user_profiles', 'roles', 'submissions', 'submission_statuses');
    legacyInsert('users', [['id' => 1, 'email' => 'x']]);
    legacyInsert('submissions', [
        ['id' => 1, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 2, 'submission_status_id' => 2],
        ['id' => 2, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => null, 'submission_status_id' => 2],
        ['id' => 3, 'user_profile_id' => 2, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
        ['id' => 4, 'user_profile_id' => 2, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
    ]);

    $report = app(DataProfiler::class)->run();

    $invalid = $report->findingsOf(FindingCode::InvalidValue);
    expect(array_map(fn ($f) => [$f->sourceTable, $f->sourceId, $f->detail], $invalid))->toBe([
        ['submissions', 1, 'submissions#1.is_submitted: bukan boolean'],
        ['submissions', 2, 'submissions#2.is_submitted: bukan boolean'],
    ])
        ->and(ids($report, FindingCode::ActiveSubmissionConflict))->toBe([3, 4])
        ->and(ids($report, FindingCode::InvalidEmail))->toBe([1]);
});

it('lists source row counts per non-technical table under a profile title', function () {
    legacyFixture('users', 'user_profiles', 'roles', 'submissions', 'submission_statuses', 'cache');
    legacyInsert('users', [['id' => 1, 'email' => 'a@itk.ac.id'], ['id' => 2, 'email' => 'b@itk.ac.id']]);

    $markdown = app(DataProfiler::class)->run()->toMarkdown();

    expect($markdown)->toStartWith('# Laporan profil data v1')
        ->toContain('## Baris sumber per tabel')
        ->toContain('| users | 2 |')
        ->toContain('| user_profiles | 0 |')
        ->not->toContain('| cache |')
        ->not->toContain('## Hitungan sumber dan target');
});

it('writes the profile report through legacy:profile', function () {
    Storage::fake('local');
    legacyFixture('users', 'user_profiles', 'roles', 'submissions', 'submission_statuses');
    legacyInsert('users', [['id' => 1, 'email' => 'x']]);

    $this->artisan('legacy:profile')->expectsOutputToContain('invalid_email: 1')->assertExitCode(0);

    expect(Storage::disk('local')->files('legacy-migration'))->toHaveCount(2);
});
