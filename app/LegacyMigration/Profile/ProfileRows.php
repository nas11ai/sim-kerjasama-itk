<?php

namespace App\LegacyMigration\Profile;

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use Closure;

/**
 * Profil ada untuk menemukan data kotor, jadi satu sel yang bentuknya salah
 * tidak boleh menghentikan pemeriksaan: baris itu dicatat sebagai
 * invalid_value lalu baris berikutnya diperiksa.
 */
final class ProfileRows
{
    /**
     * @param  iterable<object>  $rows
     * @param  Closure(LegacyRow): void  $inspect
     */
    public static function each(MigrationReport $report, string $table, iterable $rows, Closure $inspect): void
    {
        foreach ($rows as $row) {
            try {
                $inspect(LegacyRow::of($table, $row));
            } catch (InvalidLegacyValue $e) {
                $report->add(self::invalidValue($e));
            }
        }
    }

    public static function invalidValue(InvalidLegacyValue $e): Finding
    {
        return new Finding(DataProfiler::STEP, FindingCode::InvalidValue, $e->table, $e->rowId, $e->getMessage());
    }
}
