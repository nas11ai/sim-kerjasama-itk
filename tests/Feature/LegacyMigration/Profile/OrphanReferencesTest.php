<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\OrphanReferences;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('flags a child whose parent row is gone and ignores nulls', function () {
    legacyFixture('submissions', 'user_profiles', 'submission_members');
    legacyInsert('user_profiles', [['id' => 1]]);
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 99]]);
    legacyInsert('submission_members', [['id' => 1, 'submission_id' => 10, 'user_profile_id' => null]]);
    $report = new MigrationReport;

    (new OrphanReferences)->run(app(LegacySource::class), $report);

    expect(array_map(fn ($f) => [$f->sourceTable, $f->sourceId, $f->detail], $report->findingsOf(FindingCode::OrphanReference)))
        ->toBe([['submissions', 11, 'user_profile_id → user_profiles']]);
});

it('skips columns whose parent table the source does not have', function () {
    legacyFixture('submissions');
    legacyInsert('submissions', [['id' => 1, 'scheme_id' => 5]]);
    $report = new MigrationReport;

    (new OrphanReferences)->run(app(LegacySource::class), $report);

    expect($report->findings())->toBe([]);
});

it('does not scan technical tables', function () {
    legacyFixture('users');
    $report = new MigrationReport;

    (new OrphanReferences)->run(app(LegacySource::class), $report);

    expect($report->findings())->toBe([]);
});
