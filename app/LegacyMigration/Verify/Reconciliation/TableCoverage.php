<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacyTables;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateActivityLogs;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\DB;

/**
 * Setiap tabel dump yang dibaca langkah diarsip di legacy_records. Tabel berisi yang tidak diarsip berarti tidak
 * ada langkah yang memindahkannya. Tabel teknis dan log aktivitas (keputusan builder MIG-5 butir 2) dikecualikan.
 */
final class TableCoverage implements VerifyCheck
{
    public const NAME = 'rekonsiliasi-tabel';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $archived = [];
        foreach (DB::table('legacy_records')->select('source_table')->distinct()->get() as $raw) {
            $archived[LegacyRow::of('legacy_records', $raw)->string('source_table')] = true;
        }
        $excluded = [...LegacyTables::TECHNICAL, MigrateActivityLogs::TABLE];
        $empty = [];
        foreach ($c->source->tables() as $table) {
            if (isset($archived[$table]) || in_array($table, $excluded, true)) {
                continue;
            }
            $rows = $c->source->count($table);
            if ($rows === 0) {
                $empty[] = $table;

                continue;
            }
            $c->report->add(new Finding(self::NAME, FindingCode::UnexplainedDifference, $table, null, "{$rows} baris {$table} tidak dipindah dan tidak diarsip"));
        }
        // Satu baris untuk semua tabel kosong (B38), bukan satu baris per tabel.
        if ($empty !== []) {
            $c->report->notChecked(self::NAME, count($empty).' tabel kosong di v1: '.implode(', ', $empty));
        }
    }
}
