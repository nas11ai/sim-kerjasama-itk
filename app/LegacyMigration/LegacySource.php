<?php

namespace App\LegacyMigration;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use PDO;
use RuntimeException;
use WeakMap;

/**
 * Pintu satu-satunya ke database v1 (koneksi `legacy`). Hanya dibaca: sesi
 * dikunci hanya-baca sekali per PDO.
 */
final class LegacySource
{
    public const CONNECTION = 'legacy';

    /** @var WeakMap<PDO, true> */
    private WeakMap $guarded;

    public function __construct(private readonly DatabaseManager $db)
    {
        $this->guarded = new WeakMap;
    }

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
        $connection = $this->db->connection(self::CONNECTION);
        $pdo = $connection->getPdo();
        if (!isset($this->guarded[$pdo])) {
            $connection->statement($this->readOnlyStatement($connection->getDriverName()));
            $this->guarded[$pdo] = true;
        }

        return $connection;
    }

    private function readOnlyStatement(string $driver): string
    {
        return match ($driver) {
            'mariadb', 'mysql' => 'SET SESSION TRANSACTION READ ONLY',
            'sqlite' => 'PRAGMA query_only = ON',
            default => throw new RuntimeException('driver sumber tidak didukung'),
        };
    }
}
