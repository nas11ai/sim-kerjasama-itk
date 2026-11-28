<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Files\LegacyFiles;
use App\LegacyMigration\Report\MigrationReport;

/**
 * Satu kali jalan legacy:migrate ke target kosong (desain §6.1): muat berkas aturan dan akar storage v1,
 * lalu jalankan langkah. Saat ada yang dilempar, kegagalannya sudah tercatat di $report.
 */
final readonly class LegacyMigrator
{
    public function __construct(
        private MigrationRunner $runner,
        private StepRegistry $registry,
        private LegacySource $source,
        private IdMap $ids,
    ) {}

    public function migrate(MigrationReport $report, ?string $until): void
    {
        $rules = $this->runner->prepare($report, static fn (): RuleBook => RuleBook::fromFile(database_path('legacy/rules.php')));
        $files = $this->runner->prepare($report, static fn (): LegacyFiles => LegacyFiles::fromConfig($report));
        $context = new MigrationContext($this->source, $this->ids, new ArchiveWriter($report), $report, $rules, $files);

        // Langkah di-resolve di sini karena SchemeLimits dibaca dari berkas saat langkah skema dibangun.
        $steps = $this->runner->prepare($report, fn (): array => $this->registry->steps());

        $this->runner->run($steps, $context, $until);
    }
}
