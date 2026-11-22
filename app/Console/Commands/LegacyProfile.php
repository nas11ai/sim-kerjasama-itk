<?php

namespace App\Console\Commands;

use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\ReportStore;
use Illuminate\Console\Command;

/**
 * Profil kualitas data v1 (desain §3, §5). Hanya membaca; laporan berisi id
 * baris dan hitungan, tanpa data pribadi.
 */
class LegacyProfile extends Command
{
    protected $signature = 'legacy:profile
        {--report= : Path dasar laporan tanpa ekstensi (ditambah .md dan .json)}';

    protected $description = 'Profil kualitas data SIMPAS v1 tanpa mengubah apa pun';

    public function handle(DataProfiler $profiler, ReportStore $store): int
    {
        $report = $profiler->run();
        $reportPath = $this->option('report');

        $paths = $store->write($report, 'profile', is_string($reportPath) && $reportPath !== '' ? $reportPath : null);
        $this->line("Laporan: {$paths[0]}");
        $this->line("Laporan JSON: {$paths[1]}");

        foreach (FindingCode::cases() as $code) {
            $total = count($report->findingsOf($code));
            if ($total > 0) {
                $this->line("{$code->value}: {$total}");
            }
        }

        $this->info('Profil selesai.');

        return self::SUCCESS;
    }
}
