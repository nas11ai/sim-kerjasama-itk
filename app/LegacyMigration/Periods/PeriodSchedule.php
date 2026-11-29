<?php

namespace App\LegacyMigration\Periods;

use App\Enums\DeadlineType;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\PeriodDates;
use Carbon\CarbonImmutable;

/**
 * Kalender satu periode v1: tanggal berkas pemilik untuk periode aktif yang diisi, selain itu turunan v1
 * (PeriodCalendar, keputusan pemilik P9 dan P16). Detail temuannya hanya nama kolom dan tanggal.
 */
final readonly class PeriodSchedule
{
    public function __construct(
        private LegacyRow $row,
        private CarbonImmutable $close,
        private int $cycles,
        private PeriodDates $dates,
    ) {}

    /**
     * @return list<string> kunci berkas pemilik yang belum diisi; kosong bila kalendernya diturunkan dari v1
     */
    public function absent(): array
    {
        return $this->fromOwner() ? $this->dates->missing($this->row->id(), $this->cycles) : [];
    }

    /**
     * @return list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>
     */
    public function dates(): array
    {
        if (!$this->fromOwner()) {
            return PeriodCalendar::fromV1($this->close, $this->end(), $this->cycles, $this->acceptsOutputs() ? PeriodCalendar::followUpUntil() : null);
        }

        $owner = $this->dates->dates($this->row->id(), $this->cycles);
        PeriodDateOrder::afterClose($this->row->id(), $this->close, $owner);

        return [['type' => DeadlineType::Submit, 'cycle' => null, 'at' => $this->close], ...$owner];
    }

    /**
     * @return list<string> detail temuan derived_value untuk kalender yang diturunkan
     */
    public function derivations(): array
    {
        if ($this->fromOwner()) {
            return [];
        }
        $details = [];
        if ($this->acceptsOutputs()) {
            $until = PeriodCalendar::followUpUntil()->format('Y-m-d H:i');
            $details[] = "can_update_luaran di v1: laporan monev dan unggah luaran terbuka sampai {$until} WITA (v1 tanpa tenggat); tutup atau geser lewat Perpanjang Periode";
        }
        if ($this->isActive()) {
            $details[] = 'periode aktif tanpa tanggal pemilik: setiap langkah sesudah pengiriman terbuka sampai akhir periode v1 ('
                .$this->end()->format('Y-m-d H:i').' WITA); geser lewat Perpanjang Periode bila perlu';
        }

        return $details;
    }

    private function fromOwner(): bool
    {
        return $this->isActive() && $this->dates->provided($this->row->id());
    }

    /**
     * Aktif = penutupan terakhir masih di depan; jam dinding Makassar dibandingkan sebagai instan, bukan sebagai tanggal.
     */
    private function isActive(): bool
    {
        return $this->end()->isFuture();
    }

    private function end(): CarbonImmutable
    {
        return $this->row->localDateTime('last_progress_time') ?? $this->close;
    }

    /**
     * v1 menerima luaran dan laporan monev periode ini tanpa tenggat. Null di fixture lama = tidak.
     */
    private function acceptsOutputs(): bool
    {
        return $this->row->has('can_update_luaran') && ($this->row->nullableInt('can_update_luaran') ?? 0) === 1;
    }
}
