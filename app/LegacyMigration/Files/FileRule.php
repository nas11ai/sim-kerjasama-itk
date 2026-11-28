<?php

namespace App\LegacyMigration\Files;

/**
 * Aturan satu jenis file v1. Alasan penolakan hanya teks tetap, tanpa nilai dari sumber.
 */
interface FileRule
{
    /**
     * @return string|null alasan menolak, atau null bila file boleh disalin
     */
    public function rejection(string $extension, int $bytes, string $absolutePath): ?string;
}
