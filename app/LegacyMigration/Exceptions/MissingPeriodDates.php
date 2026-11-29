<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

final class MissingPeriodDates extends RuntimeException
{
    /**
     * @param  array<int, list<string>>  $missing  id periode v1 aktif dengan entri pemilik => kunci yang belum diisi
     */
    public static function for(array $missing): self
    {
        $parts = [];
        foreach ($missing as $id => $keys) {
            $parts[] = "#{$id} (".implode(', ', $keys).')';
        }

        return new self('Tanggal periode aktif di database/legacy/period_dates.php belum lengkap (isi semua kunci, atau hapus entrinya supaya diturunkan dari v1): '.implode(', ', $parts));
    }
}
