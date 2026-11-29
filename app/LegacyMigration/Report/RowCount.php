<?php

namespace App\LegacyMigration\Report;

/** Hitungan baris satu langkah: tabel sumber v1 dan tabel target v2. */
final readonly class RowCount
{
    public function __construct(
        public string $step,
        public string $sourceTable,
        public int $sourceRows,
        public string $targetTable,
        public int $targetRows,
    ) {}

    /**
     * @return array{step: string, source_table: string, source_rows: int, target_table: string, target_rows: int}
     */
    public function toArray(): array
    {
        return [
            'step' => $this->step,
            'source_table' => $this->sourceTable,
            'source_rows' => $this->sourceRows,
            'target_table' => $this->targetTable,
            'target_rows' => $this->targetRows,
        ];
    }

    /**
     * @return list<string|int> sel baris tabel laporan, urut sama dengan kolomnya
     */
    public function cells(): array
    {
        return array_values($this->toArray());
    }
}
