<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Reconciliation\RowCounts;
use App\LegacyMigration\Verify\VerifyContext;

function rowCountsVerify(RowCount $count, Finding ...$findings): MigrationReport
{
    $migrate = new MigrationReport;
    $migrate->count($count);
    foreach ($findings as $finding) {
        $migrate->add($finding);
    }
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');
    app(RowCounts::class)->run(new VerifyContext(app(LegacySource::class), $report, MigrateReportJson::fromJson($migrate->toJson())));

    return $report;
}

it('flags rows lost without a finding', function () {
    $report = rowCountsVerify(
        new RowCount('pengajuan', 'submissions', 3, 'form_submissions', 1),
        new Finding('pengajuan', FindingCode::OrphanReference, 'submissions', 5, 'periode tidak dimigrasikan'),
    );

    $differences = $report->findingsOf(FindingCode::UnexplainedDifference);
    expect($differences)->toHaveCount(1)
        ->and($differences[0]->step)->toBe('rekonsiliasi-baris')
        ->and($differences[0]->reference())->toBe('submissions')
        ->and($differences[0]->detail)->toBe('1 baris submissions hilang tanpa temuan')
        ->and(json_decode($report->toJson(), true)['counts'])->toBe([[
            'step' => 'pengajuan', 'source_table' => 'submissions', 'source_rows' => 3, 'target_table' => 'form_submissions', 'target_rows' => 1,
        ]]);
});

it('accepts differences explained by skip findings', function () {
    $report = rowCountsVerify(
        new RowCount('pengajuan', 'submissions', 3, 'form_submissions', 1),
        new Finding('pengajuan', FindingCode::OrphanReference, 'submissions', 5, 'periode tidak dimigrasikan'),
        new Finding('pengajuan', FindingCode::OrphanReference, 'submissions', 5, 'skema tidak dimigrasikan'),
        new Finding('pengajuan', FindingCode::UnknownStatus, 'submissions', 6, 'status tidak dikenal'),
        new Finding('pengajuan', FindingCode::DerivedValue, 'submissions', 7, 'created_at diturunkan'),
    );

    expect($report->findings())->toBe([]);
});

it('counts only skip findings of the same step and table with an id', function () {
    $report = rowCountsVerify(
        new RowCount('aktivitas', 'user_activity_logs', 3, 'activity_log', 1),
        new Finding('aktivitas', FindingCode::NotMigrated, 'user_activity_logs', null, '9 baris GET/HEAD'),
        new Finding('pengajuan', FindingCode::OrphanReference, 'user_activity_logs', 1, 'langkah lain'),
        new Finding('aktivitas', FindingCode::OrphanReference, 'users', 2, 'tabel lain'),
        new Finding('aktivitas', FindingCode::MissingFile, 'user_activity_logs', 3, 'bukan kode lewati'),
    );

    expect(array_map(static fn (Finding $finding): string => $finding->detail, $report->findingsOf(FindingCode::UnexplainedDifference)))
        ->toBe(['2 baris user_activity_logs hilang tanpa temuan']);
});

it('ignores pairs that are not one to one', function (string $step, string $table) {
    expect(rowCountsVerify(new RowCount($step, $table, 10, 'target', 3))->findings())->toBe([]);
})->with([
    'laporan monev' => ['laporan-monev', 'submissions'],
    'file luaran' => ['luaran', 'books.file_path'],
    'kursi monev' => ['penilaian-monev', 'submission_monevs'],
    'lampiran pengumuman' => ['pengumuman', 'post_files'],
]);

it('checks every one to one pair of the new steps', function (string $step, string $table) {
    expect(rowCountsVerify(new RowCount($step, $table, 2, 'target', 1))->findingsOf(FindingCode::UnexplainedDifference))->toHaveCount(1);
})->with([
    ['luaran', 'intellectual_properties'],
    ['luaran', 'publication_histories'],
    ['pengumuman', 'posts'],
    ['aktivitas', 'user_activity_logs'],
]);

it('shows a negative difference only in the counts', function () {
    $report = rowCountsVerify(new RowCount('pengajuan', 'submissions', 1, 'form_submissions', 2));

    expect($report->findings())->toBe([])
        ->and(json_decode($report->toJson(), true)['counts'][0]['target_rows'])->toBe(2);
});
