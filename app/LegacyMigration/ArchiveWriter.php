<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan baris mentah v1 sebagai jsonb di `legacy_records` (database v2).
 * Kolom di $dropColumns tidak ikut diarsipkan, misalnya payload log yang memuat kata sandi.
 * Byte NUL di nilai teks tidak bisa disimpan jsonb: dibuang dan dilaporkan per kolom.
 */
final class ArchiveWriter
{
    private const BATCH = 500;

    public function __construct(private readonly MigrationReport $report) {}

    /**
     * @param  iterable<LegacyRow>  $rows
     * @param  list<string>  $dropColumns
     */
    public function archive(string $sourceTable, iterable $rows, array $dropColumns = []): int
    {
        $drop = array_flip($dropColumns);
        $batch = [];
        $stored = 0;

        foreach ($rows as $row) {
            $batch[] = [
                'source_table' => $sourceTable,
                'source_id' => $row->id(),
                'payload' => json_encode($this->withoutNul($sourceTable, $row->id(), array_diff_key($row->toArray(), $drop)), JSON_THROW_ON_ERROR),
            ];
            if (count($batch) < self::BATCH) {
                continue;
            }
            $stored += $this->flush($batch);
            $batch = [];
        }

        return $stored + $this->flush($batch);
    }

    /**
     * @param  array<string, scalar|null>  $values
     * @return array<string, scalar|null>
     */
    private function withoutNul(string $sourceTable, int $id, array $values): array
    {
        foreach ($values as $column => $value) {
            if (!is_string($value) || !str_contains($value, "\0")) {
                continue;
            }
            $values[$column] = str_replace("\0", '', $value);
            $this->report->add(new Finding('arsip', FindingCode::InvalidValue, $sourceTable, $id, "{$column} memuat byte NUL, dibuang dari arsip"));
        }

        return $values;
    }

    /**
     * @param  list<array{source_table: string, source_id: int, payload: string}>  $batch
     */
    private function flush(array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        DB::table('legacy_records')->insert($batch);

        return count($batch);
    }
}
