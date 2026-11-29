<?php

namespace App\LegacyMigration\Periods;

use App\LegacyMigration\Exceptions\InvalidRule;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\RuleValue;
use Carbon\CarbonImmutable;

/**
 * Satu tanggal di database/legacy/period_dates.php: 'YYYY-MM-DD HH:MM' jam dinding Makassar, atau null (belum diisi).
 */
final class OwnerDate
{
    private const FORMAT = 'Y-m-d H:i';

    public static function parse(int $periodId, string $key, RuleValue $value): ?CarbonImmutable
    {
        if ($value->isNull()) {
            return null;
        }

        $text = $value->string() ?? '';
        // Pola ketat dulu: createFromFormat melempar pada teks yang tidak cocok.
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $text) !== 1 || !CarbonImmutable::canBeCreatedFromFormat($text, self::FORMAT)) {
            throw InvalidRule::at('submission_periods', $periodId, $key, 'harus "YYYY-MM-DD HH:MM"');
        }
        $at = CarbonImmutable::parse($text, LegacyRow::LOCAL_ZONE);
        // Round trip menolak tanggal yang digulung ('2026-02-31').
        if ($at->format(self::FORMAT) !== $text) {
            throw InvalidRule::at('submission_periods', $periodId, $key, 'harus "YYYY-MM-DD HH:MM"');
        }

        return $at;
    }
}
