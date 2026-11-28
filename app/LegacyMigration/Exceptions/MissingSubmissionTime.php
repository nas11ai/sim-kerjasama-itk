<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan hanya menyebut tabel dan id v1.
 */
final class MissingSubmissionTime extends RuntimeException
{
    public static function for(string $table, int $id): self
    {
        return new self("{$table}#{$id}: created_at luaran tidak bisa diturunkan, pengajuan v2 tanpa updated_at");
    }
}
