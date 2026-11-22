<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan hanya menyebut tabel dan id, tidak pernah nilai sumber.
 */
final class MissingMapping extends RuntimeException
{
    public static function for(string $sourceTable, int $sourceId, string $targetTable): self
    {
        return new self("{$sourceTable}#{$sourceId} belum dipetakan ke {$targetTable}");
    }
}
