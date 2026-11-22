<?php

namespace App\LegacyMigration\Report;

/**
 * Satu temuan. $detail hanya boleh memuat nama kolom/tabel dan angka hitungan,
 * tidak pernah nilai sumber (data pribadi).
 */
final readonly class Finding
{
    public function __construct(
        public string $step,
        public FindingCode $code,
        public string $sourceTable,
        public ?int $sourceId,
        public string $detail,
    ) {}

    /**
     * "users#31" atau "users" bila temuan tidak menunjuk satu baris.
     */
    public function reference(): string
    {
        return $this->sourceId === null ? $this->sourceTable : "{$this->sourceTable}#{$this->sourceId}";
    }
}
