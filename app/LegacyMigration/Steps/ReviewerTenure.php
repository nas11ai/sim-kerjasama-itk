<?php

namespace App\LegacyMigration\Steps;

use Carbon\CarbonImmutable;

/**
 * Masa tugas satu orang yang dihimpun dari baris reviewer v1 per tahun (keputusan builder 5).
 * Baris dengan tahun tak terbaca ikut memperluas created_at/updated_at tetapi tidak masa tugas.
 */
final class ReviewerTenure
{
    /** @var list<int> */
    private array $ids = [];

    private ?int $firstYear = null;

    private ?int $lastYear = null;

    private ?int $lastActiveYear = null;

    private ?CarbonImmutable $createdAt = null;

    private ?CarbonImmutable $updatedAt = null;

    public function add(int $legacyId, ?int $year, bool $active): void
    {
        $this->ids[] = $legacyId;
        if ($year === null) {
            return;
        }
        $this->firstYear = min($this->firstYear ?? $year, $year);
        $this->lastYear = max($this->lastYear ?? $year, $year);
        if ($active) {
            $this->lastActiveYear = max($this->lastActiveYear ?? $year, $year);
        }
    }

    public function widen(?CarbonImmutable $createdAt, ?CarbonImmutable $updatedAt): void
    {
        if ($createdAt !== null && ($this->createdAt === null || $createdAt < $this->createdAt)) {
            $this->createdAt = $createdAt;
        }
        if ($updatedAt !== null && ($this->updatedAt === null || $updatedAt > $this->updatedAt)) {
            $this->updatedAt = $updatedAt;
        }
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return $this->ids;
    }

    public function smallestId(): ?int
    {
        return $this->ids === [] ? null : min($this->ids);
    }

    public function createdAt(): ?CarbonImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?CarbonImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Tanpa baris Aktif bertahun sah, ujung masa tugas harus ditebak.
     */
    public function isDerived(): bool
    {
        return $this->lastActiveYear === null;
    }

    public function start(): ?CarbonImmutable
    {
        if ($this->firstYear === null) {
            return $this->createdAt?->startOfDay();
        }

        return $this->day($this->firstYear, 1, 1);
    }

    public function end(): ?CarbonImmutable
    {
        $start = $this->start();
        if ($this->lastActiveYear !== null) {
            return $this->day($this->lastActiveYear, 12, 31);
        }
        $lastChange = $this->updatedAt?->startOfDay();
        $end = $this->lastYear === null ? $lastChange : $this->earlier($this->day($this->lastYear, 12, 31), $lastChange);

        return $start !== null && ($end === null || $end < $start) ? $start : $end;
    }

    private function earlier(CarbonImmutable $yearEnd, ?CarbonImmutable $lastChange): CarbonImmutable
    {
        return $lastChange !== null && $lastChange < $yearEnd ? $lastChange : $yearEnd;
    }

    private function day(int $year, int $month, int $day): CarbonImmutable
    {
        return new CarbonImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), 'UTC');
    }
}
