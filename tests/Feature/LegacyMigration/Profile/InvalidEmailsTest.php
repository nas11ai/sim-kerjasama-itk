<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\InvalidEmails;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('flags malformed emails and accepts padded valid ones', function () {
    legacyFixture('users');
    legacyInsert('users', [['id' => 1, 'email' => 'bukan-email'], ['id' => 2, 'email' => ' ok@itk.ac.id '], ['id' => 3, 'email' => ''], ['id' => 4, 'email' => null]]);
    $report = new MigrationReport;

    (new InvalidEmails)->run(app(LegacySource::class), $report);

    expect(ids($report, FindingCode::InvalidEmail))->toBe([1, 3, 4])
        ->and($report->toMarkdown())->not->toContain('bukan-email')->not->toContain('ok@itk.ac.id');
});
