<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Verify\CountPairs;
use App\LegacyMigration\Verify\MigrateReportJson;
use Illuminate\Support\Facades\DB;

/**
 * Baris sumber yang benar-benar dilewati: punya temuan lewati di langkah dan tabelnya, dan tidak tertulis ke v2.
 * Baris yang tertulis dengan invalid_value tidak boleh menutupi baris yang hilang tanpa temuan.
 */
final class SkippedRows
{
    private const CHUNK = 1000;

    /** @var array<string, string> tabel sumber => tabel v2 yang menyimpan legacy_id baris tertulisnya */
    private const LEGACY_ID_TABLES = ['submissions' => 'form_submissions'];

    public static function count(MigrateReportJson $migrate, string $step, string $sourceTable): int
    {
        $ids = $migrate->findingIds($step, $sourceTable, CountPairs::skipCodes($step, $sourceTable));
        $target = CountPairs::writtenMap($step, $sourceTable);
        if ($target === null || $ids === []) {
            return count($ids);
        }

        return count(array_diff_key($ids, self::written($sourceTable, $target, array_keys($ids))));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true> id sumber yang tertulis
     */
    private static function written(string $sourceTable, string $target, array $ids): array
    {
        $legacyIdTable = self::LEGACY_ID_TABLES[$sourceTable] ?? null;
        $written = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $mapped = DB::table('legacy_id_maps')->where('source_table', $sourceTable)->where('target_table', $target)
                ->whereIn('source_id', $chunk)->get(['source_id']);
            foreach ($mapped as $raw) {
                $written[LegacyRow::of('legacy_id_maps', $raw)->int('source_id')] = true;
            }
            if ($legacyIdTable === null) {
                continue;
            }
            foreach (DB::table($legacyIdTable)->whereIn('legacy_id', $chunk)->get(['legacy_id']) as $raw) {
                $written[LegacyRow::of($legacyIdTable, $raw)->int('legacy_id')] = true;
            }
        }

        return $written;
    }
}
