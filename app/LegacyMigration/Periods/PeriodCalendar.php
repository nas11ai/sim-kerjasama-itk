<?php

namespace App\LegacyMigration\Periods;

use App\Enums\DeadlineType;
use Carbon\CarbonImmutable;

/**
 * BR-FE-25 — tanggal periode v1 yang sudah berakhir (tidak ada berkas pemilik untuknya).
 */
final class PeriodCalendar
{
    /**
     * Batas Pengiriman = penutupan v1; semua tenggat lain = akhir periode, sehingga semua langkahnya tertutup.
     *
     * @return list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>
     */
    public static function closed(CarbonImmutable $close, CarbonImmutable $lastProgress, int $cycles): array
    {
        $end = $lastProgress->greaterThan($close) ? $lastProgress : $close;

        $dates = [['type' => DeadlineType::Submit, 'cycle' => null, 'at' => $close]];
        foreach ([DeadlineType::Evaluation, DeadlineType::Revision, DeadlineType::Output] as $type) {
            $dates[] = ['type' => $type, 'cycle' => null, 'at' => $end];
        }
        for ($cycle = 1; $cycle <= min($cycles, DeadlineType::MAX_CYCLE); $cycle++) {
            $dates[] = ['type' => DeadlineType::Submit, 'cycle' => $cycle, 'at' => $end];
            $dates[] = ['type' => DeadlineType::Evaluation, 'cycle' => $cycle, 'at' => $end];
        }

        return $dates;
    }
}
