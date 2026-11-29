<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\ActiveSubmissionConflicts;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('flags every submission in a group of more than one active submission', function () {
    legacyFixture('submissions');
    legacyInsert('submissions', [
        ['id' => 1, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
        ['id' => 2, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
    ]);
    $report = new MigrationReport;

    (new ActiveSubmissionConflicts)->run(app(LegacySource::class), $report);

    expect(ids($report, FindingCode::ActiveSubmissionConflict))->toBe([1, 2])
        ->and($report->findingsOf(FindingCode::ActiveSubmissionConflict)[0]->detail)->toBe('grup 2 pengajuan');
});

it('ignores rejected and unsubmitted submissions', function () {
    legacyFixture('submissions');
    legacyInsert('submissions', [
        ['id' => 1, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
        ['id' => 2, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 3],
        ['id' => 3, 'user_profile_id' => 2, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
        ['id' => 4, 'user_profile_id' => 2, 'submission_period_id' => 7, 'scheme_id' => 3, 'is_submitted' => 0, 'submission_status_id' => 2],
    ]);
    $report = new MigrationReport;

    (new ActiveSubmissionConflicts)->run(app(LegacySource::class), $report);

    expect($report->findings())->toBe([]);
});

it('does not group submissions without a period or scheme', function () {
    legacyFixture('submissions');
    legacyInsert('submissions', [
        ['id' => 1, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => null, 'is_submitted' => 1, 'submission_status_id' => 2],
        ['id' => 2, 'user_profile_id' => 1, 'submission_period_id' => 7, 'scheme_id' => null, 'is_submitted' => 1, 'submission_status_id' => 2],
        ['id' => 3, 'user_profile_id' => 1, 'submission_period_id' => null, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
        ['id' => 4, 'user_profile_id' => 1, 'submission_period_id' => null, 'scheme_id' => 3, 'is_submitted' => 1, 'submission_status_id' => 2],
    ]);
    $report = new MigrationReport;

    (new ActiveSubmissionConflicts)->run(app(LegacySource::class), $report);

    expect($report->findingsOf(FindingCode::ActiveSubmissionConflict))->toBe([]);
});
