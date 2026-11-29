<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\RuleSkip;

/**
 * Tabel file anak sebuah luaran v1: diarsip sekali, dikelompokkan per induk, urut id. Tiap baris anak melewati
 * berkas aturan seperti baris induknya (B36): `skip` dilaporkan lalu dilompati, `fix` diterapkan sebelum path dibaca.
 */
final class ChildFiles
{
    public const COLUMN = 'file_path';

    /**
     * @return array<int, list<LegacyRow>> id induk v1 => baris file berpath (baris tanpa path hanya diarsip)
     */
    public static function load(MigrationContext $context, string $step, string $table, string $parentColumn): array
    {
        $grouped = [];
        foreach (ArchivedRows::read($context, $table) as $original) {
            if (RuleSkip::applies($context, $step, $original)) {
                continue;
            }
            $row = $context->rules->apply($original);
            if (($row->nullableString(self::COLUMN) ?? '') === '') {
                continue;
            }
            $grouped[$row->int($parentColumn)][] = $row;
        }

        return $grouped;
    }
}
