<?php

namespace App\LegacyMigration\FormsV1;

/**
 * Siklus monev satu jenis v1 (keputusan builder 1-2): bernomor 1..n menurut persen yang dipakai jenis itu;
 * file berpersen ke siklus persennya, file tanpa persen ke siklus terakhir.
 */
final class V1Blueprint
{
    /**
     * @param  array<int, list<FileTypeField>>  $cycles
     * @param  array<int, int>  $numbers  persen => nomor siklus
     */
    private function __construct(
        private readonly array $cycles,
        private readonly array $numbers,
    ) {}

    public static function from(TypeUsage $usage): self
    {
        $numbers = [];
        foreach ($usage->percents as $index => $percent) {
            $numbers[$percent] = $index + 1;
        }
        // File tanpa persen dan tanpa monev berpersen tetap butuh satu siklus.
        $last = max(1, count($usage->percents));

        $cycles = [];
        for ($number = 1; $number <= count($usage->percents); $number++) {
            $cycles[$number] = [];
        }
        foreach ($usage->fileTypes as $field) {
            $number = $field->percent === null ? $last : $numbers[$field->percent];
            $cycles[$number][] = $field;
        }

        return new self($cycles, $numbers);
    }

    /**
     * Siklus monev untuk persen 70/100 di jenis ini; null bila jenis ini tidak memakai persen itu.
     */
    public function cycleOf(int $percent): ?int
    {
        return $this->numbers[$percent] ?? null;
    }

    /**
     * @return array<int, list<FileTypeField>>
     */
    public function cycles(): array
    {
        return $this->cycles;
    }

    public function cycleCount(): int
    {
        return count($this->cycles);
    }
}
