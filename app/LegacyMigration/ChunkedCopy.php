<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Report\RowCount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menyalin satu tabel sumber ke satu tabel v2 per kelompok: tiap baris diubah oleh $row (null = dilewati), kelompok
 * ditulis sekali, seluruh baris sumber diarsip, lalu satu RowCount dicatat. PostgreSQL saja (runMapped memesan id dari
 * sequence), sama dengan database v2.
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
        $this->copy($source, $target, $row, static function (array $rows) use ($target): void {
            DB::table($target)->insert(array_values($rows));
        });
    }

    /**
     * Seperti run(), ditambah legacy_id_maps sumber => target untuk setiap baris tertulis, dan hanya itu (B37). Id
     * dipesan dari sequence tabel target sebelum insert, jadi pasangannya tidak bergantung pada urutan RETURNING.
     *
     * @param  callable(LegacyRow): (array<string, scalar|CarbonImmutable|null>|null)  $row
     */
    public function runMapped(string $source, string $target, callable $row): void
    {
        $this->copy($source, $target, $row, function (array $rows) use ($source, $target): void {
            $ids = $this->reserveIds($target, count($rows));
            DB::table($target)->insert(array_map(static fn (array $values, int $id): array => ['id' => $id, ...$values], array_values($rows), $ids));
            $this->context->ids->recordMany($source, $target, array_combine(array_keys($rows), $ids));
        });
    }

    /**
     * @param  callable(LegacyRow): (array<string, scalar|CarbonImmutable|null>|null)  $row
     * @param  callable(non-empty-array<int, array<string, scalar|CarbonImmutable|null>>): void  $write  id sumber => baris target
     */
    private function copy(string $source, string $target, callable $row, callable $write): void
    {
        [$total, $written] = [0, 0];
        foreach ($this->context->source->table($source)->orderBy('id')->get()->chunk(self::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of($source, $raw), $chunk->all());
            $rows = [];
            foreach ($originals as $original) {
                $values = $row($original);
                if ($values !== null) {
                    $rows[$original->id()] = $values;
                }
            }
            if ($rows !== []) {
                $write($rows);
            }
            $this->context->archive->archive($source, $originals);
            $total += count($originals);
            $written += count($rows);
        }
        $this->context->report->count(new RowCount($this->step, $source, $total, $target, $written));
    }

    /**
     * @return list<int>
     */
    private function reserveIds(string $table, int $count): array
    {
        $rows = DB::query()->selectRaw("nextval(pg_get_serial_sequence(?, 'id')) as id", [$table])
            ->fromRaw('generate_series(1, ?)', [$count])->get();

        $ids = [];
        foreach ($rows as $raw) {
            $ids[] = LegacyRow::of($table, $raw)->int('id');
        }

        return $ids;
    }
}
