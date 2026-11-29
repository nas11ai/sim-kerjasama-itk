<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Salinan storage v1 harus ada sebelum migrasi (desain §6.5). Pesannya tidak menyebut jalurnya.
 */
final class InvalidStorageRoot extends RuntimeException
{
    public static function notReadable(): self
    {
        return new self('Jalur storage v1 (LEGACY_STORAGE_PATH) belum diatur atau bukan direktori yang bisa dibaca.');
    }
}
