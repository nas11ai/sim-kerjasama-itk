<?php

namespace App\LegacyMigration\Report;

/**
 * Satu temuan. $detail hanya boleh memuat nama kolom/tabel dan angka hitungan,
 * tidak pernah nilai sumber (data pribadi). $column = kolom v1 yang dimaksud, untuk pemeriksa yang mencocokkan per
 * kolom (B37); detail tidak pernah diurai.
 */
final readonly class Finding
{
    public function __construct(
        public string $step,
        public FindingCode $code,
        public string $sourceTable,
        public ?int $sourceId,
        public string $detail,
        public ?string $column = null,
    ) {}

    /**
     * "users#31" atau "users" bila temuan tidak menunjuk satu baris.
     */
    public function reference(): string
    {
        return $this->sourceId === null ? $this->sourceTable : "{$this->sourceTable}#{$this->sourceId}";
    }
}
