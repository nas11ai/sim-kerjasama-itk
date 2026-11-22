<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan hanya menyebut tabel, id, dan kolom. Nilai yang ditolak tidak pernah
 * ikut, supaya berkas aturan dan lognya bebas data pribadi.
 */
final class InvalidRule extends RuntimeException
{
    public static function at(string $table, int|string $id, string $column, string $reason): self
    {
        return new self("{$table}#{$id}.{$column}: {$reason}");
    }

    public static function file(string $reason): self
    {
        return new self("berkas aturan: {$reason}");
    }
}
