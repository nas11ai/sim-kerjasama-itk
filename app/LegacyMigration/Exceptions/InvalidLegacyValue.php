<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan hanya menyebut tabel, id, dan kolom. Nilai sumber tidak pernah ikut,
 * karena bisa berisi data pribadi (desain migrasi v1, bagian privasi).
 */
final class InvalidLegacyValue extends RuntimeException
{
    public static function in(string $table, int|string $id, string $column, string $reason): self
    {
        return new self("{$table}#{$id}.{$column}: {$reason}");
    }
}
