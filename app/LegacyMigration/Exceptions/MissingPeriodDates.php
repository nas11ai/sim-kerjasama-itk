<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

final class MissingPeriodDates extends RuntimeException
{
    /**
     * @param  array<int, list<string>>  $missing  id periode v1 aktif => kunci yang belum diisi
     */
    public static function for(array $missing): self
    {
        $parts = [];
        foreach ($missing as $id => $keys) {
            $parts[] = "#{$id} (".implode(', ', $keys).')';
        }

        return new self('Tanggal monev periode aktif belum diisi di database/legacy/period_dates.php: '.implode(', ', $parts));
    }
}
