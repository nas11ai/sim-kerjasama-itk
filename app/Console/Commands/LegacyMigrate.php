<?php

namespace App\Console\Commands;

use App\LegacyMigration\ArchiveWriter;
use App\LegacyMigration\FailureDescription;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\MigrationRunner;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\ReportStore;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\StepRegistry;
use Illuminate\Console\Command;
use Throwable;

/**
 * Migrasi data v1 ke database v2 yang kosong (desain §6.1). Laporan selalu
 * ditulis, juga saat persiapan atau langkah gagal.
 */
class LegacyMigrate extends Command
{
    protected $signature = 'legacy:migrate
        {--until= : Berhenti sesudah langkah dengan nama ini}
        {--report= : Path dasar laporan tanpa ekstensi (ditambah .md dan .json)}';

    protected $description = 'Migrasikan data SIMPAS v1 ke database v2 yang kosong';

    public function handle(MigrationRunner $runner, StepRegistry $registry, ReportStore $store, LegacySource $source, IdMap $ids, ArchiveWriter $archive): int
    {
        $report = new MigrationReport('Laporan migrasi v1');
        $until = $this->option('until');
        $reportPath = $this->option('report');

        $failure = null;
        try {
            $rules = $runner->prepare($report, static fn (): RuleBook => RuleBook::fromFile(database_path('legacy/rules.php')));
            $context = new MigrationContext($source, $ids, $archive, $report, $rules);
            $runner->run($registry->steps(), $context, is_string($until) && $until !== '' ? $until : null);
        } catch (Throwable $e) {
            $failure = $e;
        }

        $paths = $store->write($report, 'migrate', is_string($reportPath) && $reportPath !== '' ? $reportPath : null);
        $this->line("Laporan: {$paths[0]}");
        $this->line("Laporan JSON: {$paths[1]}");

        if ($failure !== null) {
            $this->error('Migrasi gagal: '.FailureDescription::of($failure));

            return self::FAILURE;
        }

        $this->info('Migrasi selesai.');

        return self::SUCCESS;
    }
}
