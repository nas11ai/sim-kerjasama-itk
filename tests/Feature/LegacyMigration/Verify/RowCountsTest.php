<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Reconciliation\RowCounts;
use App\LegacyMigration\Verify\VerifyContext;
use App\Models\FormSubmission;
use Illuminate\Support\Facades\DB;

function rowCountsVerify(RowCount $count, Finding ...$findings): MigrationReport
{
    $migrate = new MigrationReport;
    $migrate->count($count);
    foreach ($findings as $finding) {
        $migrate->add($finding);
    }
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');
    app(RowCounts::class)->run(new VerifyContext(app(LegacySource::class), $report, MigrateReportJson::fromJson($migrate->toJson()), RuleBook::empty()));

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
]);

it('does not let a written invalid_value row explain a row lost without a finding', function (string $step, string $table, string $target) {
    DB::table('legacy_id_maps')->insert(['source_table' => $table, 'source_id' => 1, 'target_table' => $target, 'target_id' => 50]);

    $report = rowCountsVerify(
        new RowCount($step, $table, 2, $target, 1),
        new Finding($step, FindingCode::InvalidValue, $table, 1, 'kolom dikosongkan, baris tetap ditulis'),
    );

    expect(array_map(static fn (Finding $finding): string => $finding->detail, $report->findingsOf(FindingCode::UnexplainedDifference)))
        ->toBe(["1 baris {$table} hilang tanpa temuan"]);
})->with([
    'luaran' => ['luaran', 'books', 'research_outputs'],
    'rab (B37)' => ['rab', 'submission_budget_plans', 'budget_line_items'],
    'pengguna' => ['pengguna', 'users', 'users'],
    'pengumuman' => ['pengumuman', 'posts', 'announcements'],
    'revisi' => ['revisi', 'revision_fixes', 'review_comments'],
]);

it('counts a skip finding on a row that has no id map as skipped', function () {
    DB::table('legacy_id_maps')->insert(['source_table' => 'users', 'source_id' => 1, 'target_table' => 'users', 'target_id' => 50]);

    $report = rowCountsVerify(
        new RowCount('pengguna', 'users', 3, 'users', 1),
        new Finding('pengguna', FindingCode::InvalidValue, 'users', 1, 'status v1 tidak dikenal'),
        new Finding('pengguna', FindingCode::InvalidValue, 'users', 2, 'peran v1 tidak dikenal'),
        new Finding('pengguna', FindingCode::OrphanReference, 'users', 3, 'profil tidak ada'),
    );

    expect($report->findings())->toBe([]);
});

it('treats a submission with a v2 legacy_id as written', function () {
    FormSubmission::factory()->create(['legacy_id' => 7]);

    $report = rowCountsVerify(
        new RowCount('pengajuan', 'submissions', 2, 'form_submissions', 1),
        new Finding('pengajuan', FindingCode::InvalidValue, 'submissions', 7, 'dana_usulan bukan rupiah bulat'),
    );

    expect($report->findingsOf(FindingCode::UnexplainedDifference))->toHaveCount(1);
});

it('[B37] counts an unwritten rab row with invalid_value as skipped', function () {
    $report = rowCountsVerify(
        new RowCount('rab', 'submission_budget_plans', 2, 'budget_line_items', 1),
        new Finding('rab', FindingCode::InvalidValue, 'submission_budget_plans', 1, 'harga_satuan atau total bukan rupiah bulat'),
    );

    expect($report->findings())->toBe([]);
});

it('reads invalid_value as skipped only in steps without an id map that skip with it', function (string $step, string $table, int $differences) {
    $report = rowCountsVerify(
        new RowCount($step, $table, 2, 'target', 1),
        new Finding($step, FindingCode::InvalidValue, $table, 1, 'nilai tidak sah'),
    );

    expect($report->findingsOf(FindingCode::UnexplainedDifference))->toHaveCount($differences);
})->with([
    'target luaran melewati jenis tidak dikenal' => ['target-luaran', 'submission_outers', 0],
    'review tidak memakai invalid_value' => ['review', 'reviewer_submission_revisions', 1],
    'aktivitas tidak memakai invalid_value' => ['aktivitas', 'user_activity_logs', 1],
]);

it('still counts a merged review seat as skipped although its id map points at the kept seat', function () {
    DB::table('legacy_id_maps')->insert([
        ['source_table' => 'reviewer_submission_revisions', 'source_id' => 1, 'target_table' => 'submission_reviewers', 'target_id' => 9],
        ['source_table' => 'reviewer_submission_revisions', 'source_id' => 2, 'target_table' => 'submission_reviewers', 'target_id' => 9],
    ]);

    $report = rowCountsVerify(
        new RowCount('review', 'reviewer_submission_revisions', 2, 'submission_reviewers', 1),
        new Finding('review', FindingCode::DuplicateRow, 'reviewer_submission_revisions', 2, 'kursi digabung ke #1'),
    );

    expect($report->findings())->toBe([]);
});

it('explains announcement attachments only with file, inactive, orphan, and rule findings', function () {
    $report = rowCountsVerify(
        new RowCount('pengumuman', 'post_files', 7, 'announcement_files', 1),
        new Finding('pengumuman', FindingCode::MissingFile, 'post_files', 1, 'file_path: file tidak ada'),
        new Finding('pengumuman', FindingCode::RejectedFile, 'post_files', 2, 'file_path: path tidak sah'),
        new Finding('pengumuman', FindingCode::InactiveRow, 'post_files', 3, 'Baris nonaktif di v1, tidak dipindah'),
        new Finding('pengumuman', FindingCode::OrphanReference, 'post_files', 4, 'post dilewati atau tidak ada'),
        new Finding('pengumuman', FindingCode::SkippedByRule, 'post_files', 5, 'aturan lewati'),
        new Finding('pengumuman', FindingCode::InvalidValue, 'post_files', 6, 'bukan kode lewati lampiran'),
    );

    expect(array_map(static fn (Finding $finding): string => $finding->detail, $report->findingsOf(FindingCode::UnexplainedDifference)))
        ->toBe(['1 baris post_files hilang tanpa temuan']);
});

it('checks every one to one pair of the new steps', function (string $step, string $table) {
    expect(rowCountsVerify(new RowCount($step, $table, 2, 'target', 1))->findingsOf(FindingCode::UnexplainedDifference))->toHaveCount(1);
})->with([
    ['luaran', 'intellectual_properties'],
    ['luaran', 'publication_histories'],
    ['pengumuman', 'posts'],
    ['pengumuman', 'post_files'],
    ['aktivitas', 'user_activity_logs'],
]);

it('shows a negative difference only in the counts', function () {
    $report = rowCountsVerify(new RowCount('pengajuan', 'submissions', 1, 'form_submissions', 2));

    expect($report->findings())->toBe([])
        ->and(json_decode($report->toJson(), true)['counts'][0]['target_rows'])->toBe(2);
});
