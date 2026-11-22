<?php

namespace App\LegacyMigration;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/**
 * Pintu satu-satunya ke database v1, lewat koneksi `legacy` yang terpisah dari
 * koneksi v2. Hanya dibaca menurut kesepakatan: tidak ada kode di
 * app/LegacyMigration yang menulis ke sana (pagar struktural menyusul di MIG-2).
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
     * Tabel skema aktif saja. Tanpa skema, MariaDB mendaftar tabel semua
     * database di server dan SQLite ikut database yang di-attach.
     *
     * @return list<string>
     */
    public function tables(): array
    {
        $schema = $this->connection()->getSchemaBuilder();
        $names = [];
        foreach ($schema->getTables($schema->getCurrentSchemaListing()) as $table) {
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
