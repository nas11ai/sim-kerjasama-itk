<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\LegacyRow;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan induk v2 hasil migrasi, dengan periodenya diterjemahkan balik ke id periode v1 lewat legacy_id_maps,
 * supaya sisi v2 dikelompokkan menurut periode yang benar-benar ditulis langkah pengajuan.
 */
final class MigratedParents
{
    /**
     * @return array<int, array{id: int, period: int, status: string}> legacy_id => induk v2; period 0 bila tidak terpetakan
     */
    public static function load(): array
    {
        $periods = self::v1Periods();
        $parents = [];
        $rows = DB::table('form_submissions')->whereNotNull('legacy_id')->whereNull('parent_submission_id')->orderBy('id')
            ->get(['id', 'legacy_id', 'submission_period_id', 'status']);
        foreach ($rows as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $period = $periods[$row->nullableInt('submission_period_id') ?? 0] ?? 0;
            $parents[$row->int('legacy_id')] = ['id' => $row->id(), 'period' => $period, 'status' => $row->string('status')];
        }

        return $parents;
    }

    /**
     * @return array<int, int> id periode v2 => id periode v1
     */
    private static function v1Periods(): array
    {
        $periods = [];
        $maps = DB::table('legacy_id_maps')->where('source_table', 'submission_periods')->where('target_table', 'submission_periods')
            ->get(['source_id', 'target_id']);
        foreach ($maps as $raw) {
            $map = LegacyRow::of('legacy_id_maps', $raw);
            $periods[$map->int('target_id')] = $map->int('source_id');
        }

        return $periods;
    }
}
