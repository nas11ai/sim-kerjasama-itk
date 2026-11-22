<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Report\MigrationReport;

/**
 * Satu kali jalan legacy:migrate ke target kosong (desain §6.1): muat berkas aturan,
 * lalu jalankan langkah. Saat ada yang dilempar, kegagalannya sudah tercatat di $report.
 */
final readonly class LegacyMigrator
{
    public function __construct(
        private MigrationRunner $runner,
        private StepRegistry $registry,
        private LegacySource $source,
        private IdMap $ids,
        private ArchiveWriter $archive,
    ) {}

    public function migrate(MigrationReport $report, ?string $until): void
    {
        $rules = $this->runner->loadRules($report, database_path('legacy/rules.php'));
        $context = new MigrationContext($this->source, $this->ids, $this->archive, $report, $rules);

        $this->runner->run($this->registry->steps(), $context, $until);
    }
}
