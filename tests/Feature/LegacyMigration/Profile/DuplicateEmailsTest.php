<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\Checks\DuplicateEmails;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('matches emails across case and surrounding spaces', function () {
    legacyFixture('users');
    legacyInsert('users', [['id' => 1, 'email' => 'Dosen@itk.ac.id '], ['id' => 2, 'email' => 'dosen@itk.ac.id'], ['id' => 3, 'email' => 'lain@itk.ac.id']]);
    $report = new MigrationReport;

    (new DuplicateEmails)->run(app(LegacySource::class), $report);

    expect(ids($report, FindingCode::DuplicateEmail))->toBe([1, 2])
        ->and($report->findingsOf(FindingCode::DuplicateEmail)[0]->detail)->toBe('grup 2 akun')
        ->and($report->toMarkdown())->not->toContain('dosen@itk.ac.id')->not->toContain('Dosen@itk.ac.id');
});

it('reports nothing when all emails differ', function () {
    legacyFixture('users');
    legacyInsert('users', [['id' => 1, 'email' => 'a@itk.ac.id'], ['id' => 2, 'email' => 'b@itk.ac.id']]);
    $report = new MigrationReport;

    (new DuplicateEmails)->run(app(LegacySource::class), $report);

    expect($report->findings())->toBe([]);
});
