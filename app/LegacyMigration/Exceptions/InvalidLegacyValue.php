<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan hanya menyebut tabel, id, dan kolom. Nilai sumber tidak pernah ikut,
 * karena bisa berisi data pribadi (desain migrasi v1, bagian privasi).
 * $rowId null bila baris tidak punya id bilangan bulat.
 */
final class InvalidLegacyValue extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly string $table,
        public readonly ?int $rowId,
    ) {
        parent::__construct($message);
    }

    public static function in(string $table, int|string $id, string $column, string $reason): self
    {
        return new self("{$table}#{$id}.{$column}: {$reason}", $table, self::rowId($id));
    }

    private static function rowId(int|string $id): ?int
    {
        if (is_int($id)) {
            return $id;
        }

        return preg_match('/\A[1-9]\d{0,17}\z/', $id) === 1 ? (int) $id : null;
    }
}
