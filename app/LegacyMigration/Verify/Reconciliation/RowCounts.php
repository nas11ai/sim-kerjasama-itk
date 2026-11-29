<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Verify\CountPairs;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;

/**
 * Desain §6.7 — setiap hitungan legacy:migrate ikut laporan verify; untuk pasangan satu-satu, baris sumber yang
 * tidak sampai ke target dan tidak dijelaskan temuan lewati pada baris yang tidak tertulis ditagih. Selisih negatif
 * hanya tampil di tabel.
 */
final class RowCounts implements VerifyCheck
{
    public const NAME = 'rekonsiliasi-baris';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        foreach ($c->migrate->counts() as $count) {
            $c->report->count(new RowCount($count['step'], $count['source_table'], $count['source_rows'], $count['target_table'], $count['target_rows']));
            if (!CountPairs::isOneToOne($count['step'], $count['source_table'])) {
                continue;
            }
            $lost = $count['source_rows'] - $count['target_rows'] - SkippedRows::count($c->migrate, $count['step'], $count['source_table']);
            if ($lost > 0) {
                $c->report->add(new Finding(self::NAME, FindingCode::UnexplainedDifference, $count['source_table'], null, "{$lost} baris {$count['source_table']} hilang tanpa temuan"));
            }
        }
    }
}
