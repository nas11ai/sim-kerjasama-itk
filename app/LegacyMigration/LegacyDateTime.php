<?php

namespace App\LegacyMigration;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Teks DATE/DATETIME v1 menjadi instan, dengan format persis yang dicek balik: parser longgar mengubah '2024-02-30'
 * jadi 1 Maret dan menerima 'next monday'. B29 f: pecahan 1..6 digit dan pemisah ISO `T` diterima; zona waktu tidak.
 */
final class LegacyDateTime
{
    private const DATE = 'Y-m-d';

    private const DATE_TIME_MICRO = 'Y-m-d H:i:s.u';

    /**
     * @return CarbonImmutable|false false bila teksnya bukan tanggal yang sah
     */
    public static function parse(string $value, string $zone): CarbonImmutable|false
    {
        $canonical = self::canonical($value);
        $format = str_contains($canonical, ' ') ? self::DATE_TIME_MICRO : self::DATE;
        $parsed = DateTimeImmutable::createFromFormat('!'.$format, $canonical, new DateTimeZone($zone));
        if ($parsed === false || $parsed->format($format) !== $canonical) {
            return false;
        }

        return CarbonImmutable::instance($parsed)->setTimezone(date_default_timezone_get());
    }

    /**
     * 'Y-m-d H:i:s[.f]' atau 'Y-m-d\TH:i:s[.f]' menjadi 'Y-m-d H:i:s.uuuuuu'; teks lain dikembalikan apa adanya supaya
     * pemeriksaan balik menolaknya.
     */
    private static function canonical(string $value): string
    {
        if (preg_match('/\A(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?\z/', $value, $match) !== 1) {
            return $value;
        }

        return "{$match[1]} {$match[2]}.".str_pad($match[3] ?? '', 6, '0');
    }
}
