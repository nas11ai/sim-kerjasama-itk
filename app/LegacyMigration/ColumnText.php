<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Teks bebas v1 (varchar 255) ke kolom teks v2 yang bisa lebih pendek. Panjang kolom dibaca dari skema target, jadi
 * tidak ada angka kedua yang bisa berselisih dengan migration. Kelebihan dipotong per karakter dan dilaporkan.
 */
final class ColumnText
{
    /** @var array<string, array<string, int|null>> tabel => kolom => panjang (null = tanpa batas) */
    private array $lengths = [];

    public function __construct(
        private readonly MigrationContext $context,
        private readonly string $step,
    ) {}

    /**
     * @param  string  $target  "tabel.kolom" v2
     */
    public function length(string $target): ?int
    {
        [$table, $column] = explode('.', $target, 2);
        $this->lengths[$table] ??= self::columns($table);
        if (!array_key_exists($column, $this->lengths[$table])) {
            throw new InvalidArgumentException("Kolom target tidak ada: {$target}");
        }

        return $this->lengths[$table][$column];
    }

    public function fits(string $target, string $value): bool
    {
        $length = $this->length($target);

        return $length === null || mb_strlen($value) <= $length;
    }

    /**
     * Baris utuhnya tetap di legacy_records. $reserve karakter disisakan untuk akhiran yang ditambahkan pemanggil.
     */
    public function fit(LegacyRow $row, string $target, string $value, int $reserve = 0): string
    {
        $length = $this->length($target);
        if ($length === null || mb_strlen($value) + $reserve <= $length) {
            return $value;
        }
        $column = explode('.', $target, 2)[1];
        $this->context->report->add(new Finding($this->step, FindingCode::InvalidValue, $row->table(), $row->id(), "{$column} dipotong ke {$length} karakter"));

        return mb_substr($value, 0, $length - $reserve);
    }

    /**
     * Panjang dari information_schema PostgreSQL target; text dan kolom bukan teks tanpa batas (null).
     *
     * @return array<string, int|null>
     */
    private static function columns(string $table): array
    {
        $lengths = [];
        $columns = DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('table_name', $table)
            ->get(['column_name', 'character_maximum_length']);
        foreach ($columns as $raw) {
            $column = LegacyRow::of('information_schema.columns', $raw);
            $lengths[$column->string('column_name')] = $column->nullableInt('character_maximum_length');
        }

        return $lengths;
    }
}
