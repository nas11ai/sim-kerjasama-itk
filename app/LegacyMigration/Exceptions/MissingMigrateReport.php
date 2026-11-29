<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan tanpa path: path laporan dipilih operator dan tidak perlu ikut laporan.
 */
final class MissingMigrateReport extends RuntimeException
{
    public static function notFound(): self
    {
        return new self('laporan legacy:migrate tidak ditemukan');
    }

    public static function malformed(string $what): self
    {
        return new self("laporan legacy:migrate tidak sah: {$what}");
    }
}
