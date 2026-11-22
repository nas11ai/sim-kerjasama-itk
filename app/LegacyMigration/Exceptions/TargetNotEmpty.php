<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Migrasi hanya jalan ke database v2 yang kosong (desain §6.1).
 */
final class TargetNotEmpty extends RuntimeException
{
    public static function because(string $table): self
    {
        return new self("Target tidak kosong: {$table} sudah berisi baris. Buang dan buat ulang database sebelum migrasi.");
    }
}
