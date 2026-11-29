<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\NidnQuality;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('treats placeholder NIDNs as missing, not duplicated', function () {
    legacyFixture('user_profiles');
    legacyInsert('user_profiles', [['id' => 1, 'nidn' => '-'], ['id' => 2, 'nidn' => '-'], ['id' => 3, 'nidn' => ''], ['id' => 4, 'nidn' => '000'], ['id' => 5, 'nidn' => null], ['id' => 6, 'nidn' => '0010069201'], ['id' => 7, 'nidn' => ' 0010069201'], ['id' => 8, 'nidn' => '0010069999']]);
    $report = new MigrationReport;

    (new NidnQuality)->run(app(LegacySource::class), $report);

    expect(ids($report, FindingCode::MissingNidn))->toBe([1, 2, 3, 4, 5])
        ->and(ids($report, FindingCode::DuplicateNidn))->toBe([6, 7])
        ->and($report->findingsOf(FindingCode::DuplicateNidn)[0]->detail)->toBe('grup 2 profil')
        ->and($report->toMarkdown())->not->toContain('0010069201');
});
