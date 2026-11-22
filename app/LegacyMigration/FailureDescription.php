<?php

namespace App\LegacyMigration;

use PDOException;
use Throwable;

/**
 * Satu-satunya tempat yang memutuskan bagaimana kegagalan ditulis ke laporan
 * dan konsol. Pesan exception asing (terutama QueryException/PDOException)
 * bisa memuat SQL dan nilai terikat (data pribadi), jadi tidak pernah dipakai:
 * hanya nama kelas dan, untuk galat database, kode SQLSTATE. Pesan hanya
 * dipakai untuk exception di App\LegacyMigration\Exceptions, yang bebas nilai
 * sumber sejak dibuat.
 */
final class FailureDescription
{
    private const OWN_NAMESPACE = 'App\\LegacyMigration\\Exceptions\\';

    public static function of(Throwable $e): string
    {
        if (str_starts_with($e::class, self::OWN_NAMESPACE)) {
            return $e::class.': '.$e->getMessage();
        }

        $sqlState = $e instanceof PDOException ? ($e->errorInfo[0] ?? null) : null;
        if (!is_string($sqlState) || $sqlState === '') {
            return $e::class;
        }

        return $e::class.' (SQLSTATE '.$sqlState.')';
    }
}
