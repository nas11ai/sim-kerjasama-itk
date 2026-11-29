<?php

namespace App\LegacyMigration;

/**
 * Tabel sumber kecil yang dibaca utuh dan diarsip sekali.
 */
final class ArchivedRows
{
    /**
     * @return list<LegacyRow>
     */
    public static function read(MigrationContext $context, string $table): array
    {
        $rows = [];
        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $rows[] = LegacyRow::of($table, $raw);
        }
        $context->archive->archive($table, $rows);

        return $rows;
    }
}
