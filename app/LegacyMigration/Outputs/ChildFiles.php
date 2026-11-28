<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Tabel file anak sebuah luaran v1: diarsip sekali, dikelompokkan per induk, urut id.
 */
final class ChildFiles
{
    public const COLUMN = 'file_path';

    /**
     * @return array<int, list<LegacyRow>> id induk v1 => baris file berpath (baris tanpa path hanya diarsip)
     */
    public static function load(MigrationContext $context, string $table, string $parentColumn): array
    {
        $grouped = [];
        foreach (ArchivedRows::read($context, $table) as $row) {
            if (($row->nullableString(self::COLUMN) ?? '') === '') {
                continue;
            }
            $grouped[$row->int($parentColumn)][] = $row;
        }

        return $grouped;
    }
}
