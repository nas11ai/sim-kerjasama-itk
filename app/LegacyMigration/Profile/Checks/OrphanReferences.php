<?php

namespace App\LegacyMigration\Profile\Checks;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\LegacyTables;
use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Profile\ProfileCheck;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use Illuminate\Support\Str;

/**
 * Kolom `x_id` yang menunjuk baris induk yang tidak ada. Induknya tabel
 * `Str::plural(x)`, atau tabel itu sendiri untuk `parent_id`. Kolom yang
 * induknya tidak ada di sumber dilewati; nilai null bukan yatim.
 */
final class OrphanReferences implements ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void
    {
        $tables = $source->tables();

        foreach ($tables as $table) {
            if (in_array($table, LegacyTables::TECHNICAL, true)) {
                continue;
            }
            $columns = $source->columns($table);
            if (!in_array('id', $columns, true)) {
                continue;
            }
            foreach ($columns as $column) {
                $parent = $this->parentOf($table, $column);
                if ($parent === null || !in_array($parent, $tables, true)) {
                    continue;
                }
                $this->report($source, $report, $table, $column, $parent);
            }
        }
    }

    private function parentOf(string $table, string $column): ?string
    {
        if ($column === 'id' || !str_ends_with($column, '_id')) {
            return null;
        }
        if ($column === 'parent_id') {
            return $table;
        }

        return Str::plural(substr($column, 0, -3));
    }

    private function report(LegacySource $source, MigrationReport $report, string $table, string $column, string $parent): void
    {
        $orphans = $source->table($table)
            ->leftJoin("{$parent} as parent_row", "{$table}.{$column}", '=', 'parent_row.id')
            ->whereNotNull("{$table}.{$column}")
            ->whereNull('parent_row.id')
            ->orderBy("{$table}.id")
            ->select("{$table}.id")
            ->get();

        foreach ($orphans as $row) {
            $report->add(new Finding(DataProfiler::STEP, FindingCode::OrphanReference, $table, LegacyRow::of($table, $row)->id(), "{$column} → {$parent}"));
        }
    }
}
