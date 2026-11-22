<?php

namespace App\LegacyMigration;

use PDOException;
use Throwable;

/**
 * Satu-satunya tempat yang memutuskan bagaimana kegagalan ditulis ke laporan dan konsol.
 * Pesan exception asing (terutama QueryException/PDOException) bisa memuat SQL dan nilai
 * terikat (data pribadi), jadi tidak dipakai: hanya nama kelas dan, untuk galat database, SQLSTATE.
 */
final class FailureDescription
{
    /** Satu-satunya pesan yang dipakai: exception di sini bebas nilai sumber sejak dibuat. */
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
