<?php

namespace App\LegacyMigration\Files;

/**
 * Berkas dokumen v1 (keputusan builder 12): ekstensi yang bisa dieksekusi server atau browser ditolak,
 * ukuran tidak dibatasi karena v1 sudah menerimanya.
 */
final class DocumentRule implements FileRule
{
    private const BLOCKED = [
        'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'phar', 'shtml', 'htaccess',
        'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'js', 'html', 'htm', 'svg',
    ];

    public function rejection(string $extension, int $bytes, string $absolutePath): ?string
    {
        return in_array($extension, self::BLOCKED, true) ? 'ekstensi tidak diizinkan' : null;
    }
}
