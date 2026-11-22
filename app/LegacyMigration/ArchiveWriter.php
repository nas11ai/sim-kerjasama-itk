<?php

namespace App\LegacyMigration;

use Illuminate\Support\Facades\DB;

/**
 * Menyimpan baris mentah v1 sebagai jsonb di `legacy_records` (database v2).
 * Kolom di $dropColumns tidak ikut diarsipkan, misalnya payload log yang memuat kata sandi.
 */
final class ArchiveWriter
{
    private const BATCH = 500;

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
                'payload' => json_encode(array_diff_key($row->toArray(), $drop), JSON_THROW_ON_ERROR),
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
