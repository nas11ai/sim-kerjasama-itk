<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Reconciliation\FileManifest;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Baris manifest seperti yang ditulis LegacyFiles; file copied ikut ditaruh di disknya.
 */
function manifestRow(int $sourceId, string $status, string $disk = 'local', ?string $bytes = null): void
{
    $target = $status === 'copied' ? "legacy/proposal/{$sourceId}/p.pdf" : null;
    if ($target !== null && $bytes !== null) {
        Storage::disk($disk)->put($target, $bytes);
    }
    DB::table('legacy_files')->insert([
        'source_table' => 'submissions', 'source_id' => $sourceId, 'source_column' => 'proposal_file_path',
        'source_path' => "private/proposal/{$sourceId}/p.pdf", 'target_path' => $target, 'target_disk' => $disk,
        'size' => $bytes === null ? null : strlen($bytes), 'sha256' => $bytes === null ? null : hash('sha256', $bytes), 'status' => $status,
    ]);
}

function manifestVerify(): MigrationReport
{
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');
    app(FileManifest::class)->run(new VerifyContext(app(LegacySource::class), $report, MigrateReportJson::fromJson((new MigrationReport)->toJson()), RuleBook::empty()));

    return $report;
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

it('rechecks every copied file against the manifest', function () {
    manifestRow(10, 'copied', bytes: '%PDF-1.4 sama');
    manifestRow(11, 'copied', bytes: '%PDF-1.4 asli');
    manifestRow(12, 'copied', bytes: '%PDF-1.4 hilang');
    manifestRow(13, 'copied', 'public', '%PDF-1.4 publik');
    manifestRow(14, 'copied', bytes: '%PDF-1.4 pendek');
    manifestRow(15, 'missing');
    Storage::disk('local')->put('legacy/proposal/11/p.pdf', '%PDF-1.4 ubah');
    Storage::disk('local')->delete('legacy/proposal/12/p.pdf');
    Storage::disk('local')->put('legacy/proposal/14/p.pdf', '%PDF');

    $report = manifestVerify();

    expect(array_map(static fn (Finding $finding): string => "{$finding->step} {$finding->reference()}: {$finding->detail}", $report->findingsOf(FindingCode::UnexplainedDifference)))
        ->toBe([
            'rekonsiliasi-file submissions#11: proposal_file_path: checksum berbeda dengan manifest',
            'rekonsiliasi-file submissions#12: proposal_file_path: file tidak ada di disk local',
            'rekonsiliasi-file submissions#14: proposal_file_path: ukuran berbeda dengan manifest',
        ])
        ->and(json_decode($report->toJson(), true)['counts'])->toBe([
            ['step' => 'rekonsiliasi-file', 'source_table' => 'legacy_files (copied)', 'source_rows' => 5, 'target_table' => 'file cocok di disk', 'target_rows' => 2],
            ['step' => 'rekonsiliasi-file', 'source_table' => 'legacy_files (missing)', 'source_rows' => 1, 'target_table' => 'file cocok di disk', 'target_rows' => 0],
        ]);
});

it('reports nothing for an empty manifest', function () {
    $report = manifestVerify();

    expect($report->findings())->toBe([])
        ->and(json_decode($report->toJson(), true)['counts'])->toBe([]);
});
