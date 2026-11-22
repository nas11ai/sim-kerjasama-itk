<?php

namespace App\LegacyMigration;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/**
 * Pintu satu-satunya ke database v1. Sumber hanya dibaca: kelas ini tidak
 * menyediakan jalan tulis, dan koneksinya `legacy` terpisah dari koneksi v2.
 */
final class LegacySource
{
    public const CONNECTION = 'legacy';

    public function __construct(private readonly DatabaseManager $db) {}

    public function table(string $table): Builder
    {
        return $this->connection()->table($table);
    }

    public function count(string $table): int
    {
        return $this->table($table)->count();
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $names = [];
        foreach ($this->connection()->getSchemaBuilder()->getTables() as $table) {
            $names[] = $table['name'];
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    public function columns(string $table): array
    {
        return $this->connection()->getSchemaBuilder()->getColumnListing($table);
    }

    private function connection(): Connection
    {
        return $this->db->connection(self::CONNECTION);
    }
}
