<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Report\RowCount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menyalin satu tabel sumber ke satu tabel v2 per kelompok: tiap baris diubah oleh $row (null = dilewati), kelompok
 * ditulis sekali, seluruh baris sumber diarsip, lalu satu RowCount dicatat.
 */
final class ChunkedCopy
{
    /** Ukuran kelompok baca dan tulis, dipakai juga langkah yang menyalin sendiri. */
    public const BATCH = 500;

    public function __construct(
        private readonly MigrationContext $context,
        private readonly string $step,
    ) {}

    /**
     * @param  callable(LegacyRow): (array<string, scalar|CarbonImmutable|null>|null)  $row
     */
    public function run(string $source, string $target, callable $row): void
    {
        [$total, $written] = [0, 0];
        foreach ($this->context->source->table($source)->orderBy('id')->get()->chunk(self::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of($source, $raw), $chunk->all());
            $rows = array_values(array_filter(array_map($row, $originals)));
            $rows === [] || DB::table($target)->insert($rows);
            $this->context->archive->archive($source, $originals);
            $total += count($originals);
            $written += count($rows);
        }
        $this->context->report->count(new RowCount($this->step, $source, $total, $target, $written));
    }
}
