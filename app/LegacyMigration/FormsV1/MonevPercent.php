<?php

namespace App\LegacyMigration\FormsV1;

/**
 * Persen monev v1 yang tertanam di nama monev atau nama jenis file ("Monev70...", "Slide ... 100% PDF").
 */
final class MonevPercent
{
    public static function of(string $name): ?int
    {
        if (preg_match('/(?<!\d)(70|100)(?!\d)/', $name, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }
}
