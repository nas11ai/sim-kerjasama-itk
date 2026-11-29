<?php

namespace App\Console\Commands;

use App\LegacyMigration\FailureDescription;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\ReportStore;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Verifier;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rekonsiliasi dan pemeriksa invarian atas hasil legacy:migrate (desain §6.7). Hanya membaca v1 dan v2;
 * satu-satunya yang ditulis adalah laporannya.
 */
class LegacyVerify extends Command
{
    private const MIGRATE_REPORT = 'laporan-migrasi';

    private const RULES = 'berkas-aturan';

    protected $signature = 'legacy:verify
        {--migrate-report= : JSON laporan legacy:migrate (bawaan: yang terbaru di storage)}
        {--report= : Path dasar laporan tanpa ekstensi (ditambah .md dan .json)}';

    protected $description = 'Periksa hasil migrasi SIMPAS v1 tanpa mengubah apa pun';

    public function handle(Verifier $verifier, LegacySource $source, ReportStore $store): int
    {
        $report = new MigrationReport('Laporan pemeriksaan migrasi v1');
        $migrate = $this->migrateReport($report);
        $rules = $this->rules($report);
        if ($migrate !== null && $rules !== null) {
            $verifier->run(new VerifyContext($source, $report, $migrate, $rules));
        }

        $basePath = $this->option('report');
        [$markdown, $json] = $store->write($report, 'verify', is_string($basePath) && $basePath !== '' ? $basePath : null);
        $this->line("Laporan pemeriksaan: {$markdown}");
        $this->line("Laporan pemeriksaan JSON: {$json}");

        $blocking = $report->hasFailures()
            || $report->findingsOf(FindingCode::InvariantViolation) !== []
            || $report->findingsOf(FindingCode::UnexplainedDifference) !== [];
        if ($blocking) {
            $this->error('Pemeriksaan menemukan kegagalan, pelanggaran invarian, atau selisih tanpa penjelasan.');

            return self::FAILURE;
        }
        $this->info('Pemeriksaan bersih.');

        return self::SUCCESS;
    }

    /**
     * Berkas aturan yang sama dengan legacy:migrate; rusak = kegagalan di laporan ini, bukan jejak exception.
     */
    private function rules(MigrationReport $report): ?RuleBook
    {
        try {
            return RuleBook::fromFile(database_path('legacy/rules.php'));
        } catch (Throwable $e) {
            $report->fail(self::RULES, FailureDescription::of($e));

            return null;
        }
    }

    /**
     * Laporan yang hilang, rusak, atau mencatat kegagalan menjadi kegagalan di laporan ini, bukan jejak exception.
     */
    private function migrateReport(MigrationReport $report): ?MigrateReportJson
    {
        $path = $this->option('migrate-report');
        try {
            $migrate = is_string($path) && $path !== '' ? MigrateReportJson::read($path) : MigrateReportJson::latest();
        } catch (Throwable $e) {
            $report->fail(self::MIGRATE_REPORT, FailureDescription::of($e));

            return null;
        }
        if ($migrate->failed()) {
            $report->fail(self::MIGRATE_REPORT, 'laporan legacy:migrate mencatat kegagalan');
        }

        return $migrate;
    }
}
