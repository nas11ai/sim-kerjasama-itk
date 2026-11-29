<?php

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Reconciliation\TableCoverage;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\DB;

it('lists v1 tables nobody migrated', function () {
    legacyFixture('users', 'posts', 'books', 'pks', 'sessions', 'user_activity_logs');
    legacyInsert('users', [['id' => 1, 'email' => 'a@itk.test']]);
    legacyInsert('posts', [['id' => 1, 'judul' => 'Pengumuman'], ['id' => 2, 'judul' => 'Pengumuman lain']]);
    legacyInsert('sessions', [['id' => 1, 'payload' => 'teknis']]);
    legacyInsert('user_activity_logs', [['id' => 1, 'method' => 'POST']]);
    DB::table('legacy_records')->insert(['source_table' => 'users', 'source_id' => 1, 'payload' => '{}']);
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');

    app(TableCoverage::class)->run(new VerifyContext(app(LegacySource::class), $report, MigrateReportJson::fromJson((new MigrationReport)->toJson()), RuleBook::empty()));

    expect(array_map(static fn (Finding $finding): string => "{$finding->step} {$finding->reference()}: {$finding->detail}", $report->findingsOf(FindingCode::UnexplainedDifference)))
        ->toBe(['rekonsiliasi-tabel posts: 2 baris posts tidak dipindah dan tidak diarsip'])
        ->and(json_decode($report->toJson(), true)['not_checked'])->toBe([['check' => 'rekonsiliasi-tabel', 'detail' => '2 tabel kosong di v1: books, pks']]);
});
