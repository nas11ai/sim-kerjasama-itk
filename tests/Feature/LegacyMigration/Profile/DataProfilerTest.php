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

it('writes the profile report through legacy:profile', function () {
    Storage::fake('local');
    legacyFixture('users', 'user_profiles', 'roles', 'submissions', 'submission_statuses');
    legacyInsert('users', [['id' => 1, 'email' => 'x']]);

    $this->artisan('legacy:profile')->expectsOutputToContain('invalid_email: 1')->assertExitCode(0);

    expect(Storage::disk('local')->files('legacy-migration'))->toHaveCount(2);
});
