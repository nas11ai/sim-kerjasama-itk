<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\SubmissionStatuses;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('flags statuses outside 1..5 or missing from submission_statuses', function () {
    legacyFixture('submissions', 'submission_statuses');
    legacyInsert('submission_statuses', [['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4], ['id' => 5], ['id' => 7]]);
    legacyInsert('submissions', [['id' => 1, 'submission_status_id' => 2], ['id' => 2, 'submission_status_id' => 6], ['id' => 3, 'submission_status_id' => 7], ['id' => 4, 'submission_status_id' => 99]]);
    $report = new MigrationReport;

    (new SubmissionStatuses)->run(app(LegacySource::class), $report);

    expect(ids($report, FindingCode::UnknownStatus))->toBe([2, 3, 4]);
});

it('accepts statuses 1 to 5 that exist', function () {
    legacyFixture('submissions', 'submission_statuses');
    legacyInsert('submission_statuses', [['id' => 1], ['id' => 5]]);
    legacyInsert('submissions', [['id' => 1, 'submission_status_id' => 1], ['id' => 2, 'submission_status_id' => 5]]);
    $report = new MigrationReport;

    (new SubmissionStatuses)->run(app(LegacySource::class), $report);

    expect($report->findings())->toBe([]);
});
