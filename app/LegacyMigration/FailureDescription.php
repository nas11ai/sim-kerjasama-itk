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
            return $e::class.': '.$e->getMessage().self::location($e);
        }

        $sqlState = $e instanceof PDOException ? ($e->errorInfo[0] ?? null) : null;
        if (!is_string($sqlState) || $sqlState === '') {
            return $e::class.self::location($e);
        }

        return $e::class.' (SQLSTATE '.$sqlState.')'.self::location($e);
    }

    /**
     * Baris pertama di app/LegacyMigration yang terlibat, supaya kegagalan bisa dilacak tanpa pesan asing.
     */
    private static function location(Throwable $e): string
    {
        $root = app_path('LegacyMigration').DIRECTORY_SEPARATOR;
        $frames = [['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()];
        foreach ($frames as $frame) {
            $file = $frame['file'] ?? null;
            $line = $frame['line'] ?? null;
            if (!is_string($file) || !is_int($line) || !str_starts_with($file, $root)) {
                continue;
            }

            return ' di '.substr($file, strlen(base_path()) + 1).':'.$line;
        }

        return '';
    }
}
