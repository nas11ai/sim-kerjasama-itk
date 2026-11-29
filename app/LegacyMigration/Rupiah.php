<?php

namespace App\LegacyMigration;

use InvalidArgumentException;

/**
 * Rupiah bulat dari kolom dana v1, yang bisa '15000000.00'. Pecahan bukan nol ditolak karena rupiah v2 bilangan
 * bulat; tanpa float supaya tidak ada nilai yang berubah diam-diam.
 */
final class Rupiah
{
    /**
     * @throws InvalidArgumentException alasan penolakan, tanpa nilai sumber
     */
    public static function parse(string $text): int
    {
        if (preg_match('/\A0*(\d+)(?:\.0+)?\z/', $text, $match) !== 1) {
            throw new InvalidArgumentException('bukan rupiah bulat');
        }
        if ((string) (int) $match[1] !== $match[1]) {
            throw new InvalidArgumentException('di luar jangkauan bilangan bulat');
        }

        return (int) $match[1];
    }
}
