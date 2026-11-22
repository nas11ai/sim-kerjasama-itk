<?php

namespace App\LegacyMigration\Profile\Checks;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\LegacyTables;
use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Profile\ParentReference;
use App\LegacyMigration\Profile\ProfileCheck;
use App\LegacyMigration\Profile\ProfileRows;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use Illuminate\Support\Str;

/**
 * Kolom `x_id` yang menunjuk baris induk yang tidak ada; nilai null bukan yatim.
 * Pasangan yang tidak bisa diperiksa dicatat di bagian "Tidak diperiksa" laporan,
 * tidak dilewati diam-diam.
 */
final class OrphanReferences implements ProfileCheck
{
    /** @var array<string, list<string>> */
    private array $columns = [];

    public function run(LegacySource $source, MigrationReport $report): void
    {
        $tables = $source->tables();
        $bySingular = [];
        foreach ($tables as $table) {
            $bySingular[Str::singular($table)] ??= $table;
        }

        foreach ($tables as $table) {
            if (in_array($table, LegacyTables::TECHNICAL, true)) {
                continue;
            }
            if (!in_array('id', $this->columnsOf($source, $table), true)) {
                $report->notChecked(FindingCode::OrphanReference->value, "{$table} (tabel tanpa kolom id)");

                continue;
            }
            foreach ($this->columnsOf($source, $table) as $column) {
                $reference = $this->parentOf($table, $column, $bySingular);
                if ($reference === null) {
                    continue;
                }
                $gap = match (true) {
                    !in_array($reference->parent, $tables, true) => 'tabel induk tidak ada',
                    !in_array('id', $this->columnsOf($source, $reference->parent), true) => 'tabel induk tanpa kolom id',
                    default => null,
                };
                if ($gap !== null) {
                    $report->notChecked(FindingCode::OrphanReference->value, "{$table}.{$reference->label()} ({$gap})");

                    continue;
                }
                $this->report($source, $report, $reference);
            }
        }
    }

    /**
     * Induk `x_id` adalah tabel sumber yang bentuk tunggalnya `x` (`research_focus_id`
     * menunjuk `research_focuses`, bukan `research_foci`), atau `Str::plural(x)` bila
     * tidak ada; induk `parent_id` adalah tabel itu sendiri.
     *
     * @param  array<string, string>  $bySingular
     */
    private function parentOf(string $table, string $column, array $bySingular): ?ParentReference
    {
        if ($column === 'id' || !str_ends_with($column, '_id')) {
            return null;
        }
        if ($column === 'parent_id') {
            return new ParentReference($table, $column, $table);
        }
        $prefix = substr($column, 0, -3);

        return new ParentReference($table, $column, $bySingular[$prefix] ?? Str::plural($prefix));
    }

    /**
     * @return list<string>
     */
    private function columnsOf(LegacySource $source, string $table): array
    {
        return $this->columns[$table] ??= $source->columns($table);
    }

    private function report(LegacySource $source, MigrationReport $report, ParentReference $reference): void
    {
        $table = $reference->table;
        $orphans = $source->table($table)
            ->leftJoin("{$reference->parent} as parent_row", "{$table}.{$reference->column}", '=', 'parent_row.id')
            ->whereNotNull("{$table}.{$reference->column}")
            ->whereNull('parent_row.id')
            ->orderBy("{$table}.id")
            ->select("{$table}.id")
            ->get();

        ProfileRows::each($report, $table, $orphans, function (LegacyRow $row) use ($report, $reference): void {
            $report->add(new Finding(DataProfiler::STEP, FindingCode::OrphanReference, $reference->table, $row->id(), $reference->label()));
        });
    }
}
