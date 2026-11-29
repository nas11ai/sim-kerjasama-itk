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

    expect($report->findings())->toBe([])
        ->and($report->toMarkdown())->toContain('## Tidak diperiksa')
        ->toContain('orphan_reference: submissions.scheme_id → schemes (tabel induk tidak ada)');
});

it('resolves irregular plurals against the tables the source has', function () {
    legacyFixture('submissions', 'research_focuses');
    legacyInsert('research_focuses', [['id' => 1]]);
    legacyInsert('submissions', [['id' => 10, 'research_focus_id' => 1], ['id' => 11, 'research_focus_id' => 2]]);
    $report = new MigrationReport;

    (new OrphanReferences)->run(app(LegacySource::class), $report);

    expect(array_map(fn ($f) => [$f->sourceTable, $f->sourceId, $f->detail], $report->findingsOf(FindingCode::OrphanReference)))
        ->toBe([['submissions', 11, 'research_focus_id → research_focuses']])
        ->and($report->toMarkdown())->not->toContain('research_focus_id → research_foci');
});

it('checks parent_id against its own table', function () {
    legacyFixture('questionnaire_forms');
    legacyInsert('questionnaire_forms', [['id' => 1, 'parent_id' => null], ['id' => 2, 'parent_id' => 1], ['id' => 3, 'parent_id' => 9]]);
    $report = new MigrationReport;

    (new OrphanReferences)->run(app(LegacySource::class), $report);

    expect(array_map(fn ($f) => [$f->sourceTable, $f->sourceId, $f->detail], $report->findingsOf(FindingCode::OrphanReference)))
        ->toBe([['questionnaire_forms', 3, 'parent_id → questionnaire_forms']]);
});

it('does not scan technical tables', function () {
    legacyFixture('users');
    $report = new MigrationReport;

    (new OrphanReferences)->run(app(LegacySource::class), $report);

    expect($report->findings())->toBe([]);
});
