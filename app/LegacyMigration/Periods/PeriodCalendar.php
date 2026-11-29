<?php

namespace App\LegacyMigration\Periods;

use App\Enums\DeadlineType;
use Carbon\CarbonImmutable;

/**
 * BR-FE-25 — kalender periode v1 tanpa tanggal pemilik: periode yang sudah berakhir, dan periode aktif yang tidak
 * diisi di database/legacy/period_dates.php (keputusan pemilik P9). v1 hanya menggerbangi pengiriman (close_time)
 * dan akhir periode (last_progress_time), jadi v2 meniru persis itu.
 */
final class PeriodCalendar
{
    /**
     * Batas Pengiriman = penutupan v1; semua tenggat lain = akhir periode v1: periode yang berakhir tertutup seluruhnya,
     * periode aktif membuka setiap langkah sesudah pengiriman sampai akhir periodenya, seperti di v1.
     *
     * @return list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>
     */
    public static function fromV1(CarbonImmutable $close, CarbonImmutable $lastProgress, int $cycles): array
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
