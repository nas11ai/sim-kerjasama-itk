<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\MissingMapping;
use Illuminate\Support\Facades\DB;

/**
 * Peta id v1 ke id v2, disimpan di database v2 (bukan koneksi `legacy`).
 * Pencarian dimuat sekali per pasangan tabel lalu dijaga di memori. Mencatat
 * pasangan yang sama dua kali adalah bug: dibiarkan gagal di unique index.
 */
final class IdMap
{
    private const BATCH = 500;

    /** @var array<string, array<int, int>> */
    private array $cache = [];

    public function record(string $sourceTable, int $sourceId, string $targetTable, int $targetId): void
    {
        $this->recordMany($sourceTable, $targetTable, [$sourceId => $targetId]);
    }

    /**
     * @param  array<int, int>  $sourceToTarget
     */
    public function recordMany(string $sourceTable, string $targetTable, array $sourceToTarget): void
    {
        foreach (array_chunk($sourceToTarget, self::BATCH, preserve_keys: true) as $chunk) {
            $rows = [];
            foreach ($chunk as $sourceId => $targetId) {
                $rows[] = [
                    'source_table' => $sourceTable,
                    'source_id' => $sourceId,
                    'target_table' => $targetTable,
                    'target_id' => $targetId,
                ];
            }
            DB::table('legacy_id_maps')->insert($rows);
        }

        $key = $this->key($sourceTable, $targetTable);
        if (!isset($this->cache[$key])) {
            return;
        }
        foreach ($sourceToTarget as $sourceId => $targetId) {
            $this->cache[$key][$sourceId] = $targetId;
        }
    }

    public function find(string $sourceTable, int $sourceId, string $targetTable): ?int
    {
        return $this->lookup($sourceTable, $targetTable)[$sourceId] ?? null;
    }

    public function require(string $sourceTable, int $sourceId, string $targetTable): int
    {
        return $this->find($sourceTable, $sourceId, $targetTable)
            ?? throw MissingMapping::for($sourceTable, $sourceId, $targetTable);
    }

    /**
     * @return array<int, int>
     */
    private function lookup(string $sourceTable, string $targetTable): array
    {
        $key = $this->key($sourceTable, $targetTable);
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $loaded = [];
        $rows = DB::table('legacy_id_maps')
            ->where('source_table', $sourceTable)
            ->where('target_table', $targetTable)
            ->select(['source_id', 'target_id'])
            ->get();
        foreach ($rows as $row) {
            $map = LegacyRow::of('legacy_id_maps', $row);
            $loaded[$map->int('source_id')] = $map->int('target_id');
        }

        return $this->cache[$key] = $loaded;
    }

    private function key(string $sourceTable, string $targetTable): string
    {
        return $sourceTable."\0".$targetTable;
    }
}
