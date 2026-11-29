<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\ShiftedColumns;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('flags an identity column that holds a file name', function () {
    legacyFixture('user_profiles');
    legacyInsert('user_profiles', [
        ['id' => 1, 'kedaireka_id' => 'foto.PNG', 'google_scholar_id' => 'Budi Santoso'],
        ['id' => 2, 'nidn' => '0010069201'],
    ]);
    $report = new MigrationReport;

    (new ShiftedColumns)->run(app(LegacySource::class), $report);

    $findings = $report->findingsOf(FindingCode::ShiftedColumn);
    expect($findings)->toHaveCount(1)
        ->and($findings[0]->sourceId)->toBe(1)
        ->and($findings[0]->detail)->toBe('kedaireka_id berisi nama file')
        ->and($report->toMarkdown())->not->toContain('foto');
});
