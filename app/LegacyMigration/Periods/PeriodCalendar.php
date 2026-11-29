<?php

namespace App\LegacyMigration\Periods;

use App\Enums\DeadlineType;
use App\LegacyMigration\LegacyRow;
use Carbon\CarbonImmutable;

/**
 * BR-FE-25 — kalender periode v1 tanpa tanggal pemilik: periode yang sudah berakhir, dan periode aktif yang tidak
 * diisi di database/legacy/period_dates.php (keputusan pemilik P9). v1 menggerbangi pengiriman (close_time) dan akhir
 * periode (last_progress_time); periode ber-can_update_luaran tetap menerima laporan monev dan luaran sesudah akhirnya
 * (data v1 periode 2024 dan 2025), jadi kedua langkah itu dibuka sampai followUpUntil().
 */
final class PeriodCalendar
{
    /**
     * Batas Pengiriman = penutupan v1; semua tenggat lain = akhir periode v1: periode yang berakhir tertutup seluruhnya,
     * periode aktif membuka setiap langkah sesudah pengiriman sampai akhir periodenya, seperti di v1.
     *
     * @return list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>
     */
    public static function fromV1(CarbonImmutable $close, CarbonImmutable $lastProgress, int $cycles, ?CarbonImmutable $followUpUntil = null): array
    {
        $end = $lastProgress->greaterThan($close) ? $lastProgress : $close;
        // Pekerjaan lanjutan (laporan monev, unggah luaran) periode ber-can_update_luaran: v1 tanpa tenggat.
        $followUp = $followUpUntil !== null && $followUpUntil->greaterThan($end) ? $followUpUntil : $end;

        $dates = [
            ['type' => DeadlineType::Submit, 'cycle' => null, 'at' => $close],
            ['type' => DeadlineType::Evaluation, 'cycle' => null, 'at' => $end],
            ['type' => DeadlineType::Revision, 'cycle' => null, 'at' => $end],
            ['type' => DeadlineType::Output, 'cycle' => null, 'at' => $followUp],
        ];
        for ($cycle = 1; $cycle <= min($cycles, DeadlineType::MAX_CYCLE); $cycle++) {
            $dates[] = ['type' => DeadlineType::Submit, 'cycle' => $cycle, 'at' => $followUp];
            $dates[] = ['type' => DeadlineType::Evaluation, 'cycle' => $cycle, 'at' => $followUp];
        }

        return $dates;
    }

    /**
     * 31 Desember tahun sesudah migrasi dijalankan, 23:59 jam Makassar: v2 butuh tanggal, v1 tidak punya. Operator
     * menutup atau menggesernya lewat Perpanjang Periode (BR-FE-27).
     */
    public static function followUpUntil(): CarbonImmutable
    {
        return CarbonImmutable::now(LegacyRow::LOCAL_ZONE)->addYear()->endOfYear()->startOfMinute();
    }
}
