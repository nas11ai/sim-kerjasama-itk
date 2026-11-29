<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\Submissions\SubmitAudit;
use App\Queries\Monev\MonevCycles;
use Carbon\CarbonImmutable;

/**
 * B30 d — tanggal kirim laporan monev dibaca dari entri audit kirim pertamanya (FirstSubmitAt). Laporan v1 terkirim
 * mendapat satu entri berbentuk sama dengan yang dicatat SubmitMonevReport, ditulis lewat DB::table (ADR 0020 butir 2).
 */
final class MonevReportAudit
{
    /**
     * @return array{log_name: string, description: string, subject_type: string, subject_id: int, causer_type: string, causer_id: int, properties: string, created_at: CarbonImmutable, updated_at: CarbonImmutable}
     */
    public static function row(int $reportId, int $userId, int $legacyId, CarbonImmutable $at): array
    {
        return ['description' => MonevCycles::REPORT_SUBMITTED_AUDIT] + SubmitAudit::row($reportId, $userId, $legacyId, $at);
    }
}
