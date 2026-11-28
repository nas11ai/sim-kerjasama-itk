<?php

namespace App\LegacyMigration\Outputs;

use DateTimeImmutable;

/**
 * Nilai luaran v1 yang bentuknya tidak terjamin. Hasil null berarti kosong atau tidak sah: pemanggil yang
 * tahu apakah sumbernya terisi, dan melaporkannya sebagai invalid_value (keputusan builder 4).
 */
final class OutputValues
{
    /**
     * @return array{0: ?int, 1: bool} tahun 4 digit pertama (1900 s.d. 2099), dan apakah diambil dari teks yang lebih panjang
     */
    public static function year(?string $text): array
    {
        $trimmed = self::text($text);
        if ($trimmed === null || preg_match('/(?<!\d)(?:19|20)\d{2}(?!\d)/', $trimmed, $match) !== 1) {
            return [null, false];
        }

        return [(int) $match[0], $match[0] !== $trimmed];
    }

    public static function yearOfDate(?string $date): ?int
    {
        $valid = self::date($date);

        return $valid === null ? null : (int) substr($valid, 0, 4);
    }

    public static function url(?string $text): ?string
    {
        $trimmed = self::text($text);
        if ($trimmed === null || preg_match('#\Ahttps?://#i', $trimmed) !== 1) {
            return null;
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) === false ? null : $trimmed;
    }

    public static function date(?string $text): ?string
    {
        $trimmed = self::text($text);
        if ($trimmed === null) {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);

        return $parsed !== false && $parsed->format('Y-m-d') === $trimmed ? $trimmed : null;
    }

    public static function text(?string $text): ?string
    {
        $trimmed = trim($text ?? '');

        return $trimmed === '' ? null : $trimmed;
    }
}
