<?php

namespace App\LegacyMigration\Periods;

use App\Enums\DeadlineType;
use App\LegacyMigration\Exceptions\InvalidRule;
use Carbon\CarbonImmutable;

/**
 * BR-FE-17 lewat cek kesiapan BR-FE-36 (G4-W5, CohortChecks::dateOrder): urutan tanggal yang memblokir angkatan v2,
 * diperiksa hanya antar tanggal yang terisi dan tanggal sama boleh. Tanggal pemilik yang salah urut ditolak sebelum
 * periode ditulis, karena di v2 urutan itu menutup angkatan v1 bagi pengajuan baru.
 */
final class PeriodDateOrder
{
    /**
     * Urutan di dalam berkas pemilik: Batas Evaluasi <= Batas Revisi; per siklus Batas Laporan <= Batas Evaluasi;
     * Batas Laporan siklus berurutan.
     *
     * @param  array<string, CarbonImmutable|null>  $dates  kunci rata ('evaluation', 'monev.1.submit') => tanggal
     */
    public static function inFile(int $periodId, array $dates): void
    {
        foreach (self::pairs($dates) as [$earlier, $later]) {
            $before = $dates[$earlier] ?? null;
            $after = $dates[$later] ?? null;
            if ($before !== null && $after !== null && $after->lt($before)) {
                throw InvalidRule::at('submission_periods', $periodId, $later, "tidak boleh lebih awal dari {$earlier}");
            }
        }
    }

    /**
     * Batas Pengiriman (close_time) mendahului Batas Evaluasi dan Batas Laporan Monev I; sisanya mengikuti inFile().
     *
     * @param  list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>  $dates  tanggal pemilik satu periode
     */
    public static function afterClose(int $periodId, CarbonImmutable $close, array $dates): void
    {
        foreach ($dates as $date) {
            $first = ($date['type'] === DeadlineType::Evaluation && $date['cycle'] === null)
                || ($date['type'] === DeadlineType::Submit && $date['cycle'] === 1);
            if ($first && $date['at']->lt($close)) {
                $key = $date['cycle'] === null ? 'evaluation' : 'monev.1.submit';

                throw InvalidRule::at('submission_periods', $periodId, $key, 'tidak boleh lebih awal dari close_time');
            }
        }
    }

    /**
     * Siklus yang Batas Laporannya kosong dilompati, seperti cyclePairs di CohortChecks.
     *
     * @param  array<string, CarbonImmutable|null>  $dates
     * @return list<array{0: string, 1: string}>
     */
    private static function pairs(array $dates): array
    {
        $pairs = [['evaluation', 'revision']];
        $previous = null;
        for ($cycle = 1; $cycle <= DeadlineType::MAX_CYCLE; $cycle++) {
            $submit = "monev.{$cycle}.submit";
            $pairs[] = [$submit, "monev.{$cycle}.evaluation"];
            if (($dates[$submit] ?? null) === null) {
                continue;
            }
            $previous === null || $pairs[] = [$previous, $submit];
            $previous = $submit;
        }

        return $pairs;
    }
}
