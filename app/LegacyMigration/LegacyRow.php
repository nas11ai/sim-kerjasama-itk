<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Satu-satunya cara membaca nilai dari baris v1. MariaDB mengembalikan angka
 * sebagai string dan SQLite (fixture) sebagai int: pembungkus ini menyamakan
 * keduanya dan gagal keras, tanpa menyebut nilai, bila bentuknya tidak sesuai.
 */
final class LegacyRow
{
    private const LOCAL_ZONE = 'Asia/Makassar';

    private function __construct(
        private readonly string $table,
        private readonly object $row,
    ) {}

    public static function of(string $table, object $row): self
    {
        return new self($table, $row);
    }

    public function table(): string
    {
        return $this->table;
    }

    public function id(): int
    {
        return $this->int('id');
    }

    public function has(string $column): bool
    {
        return property_exists($this->row, $column);
    }

    public function int(string $column): int
    {
        return $this->nullableInt($column) ?? throw $this->invalid($column, 'null, harus bilangan bulat');
    }

    public function nullableInt(string $column): ?int
    {
        $value = $this->raw($column);
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        throw $this->invalid($column, 'bukan bilangan bulat');
    }

    public function string(string $column): string
    {
        return $this->nullableString($column) ?? throw $this->invalid($column, 'null, harus teks');
    }

    public function nullableString(string $column): ?string
    {
        $value = $this->raw($column);
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw $this->invalid($column, 'bukan teks');
    }

    public function bool(string $column): bool
    {
        $value = $this->raw($column);
        if ($value === 1 || $value === '1' || $value === true) {
            return true;
        }
        if ($value === 0 || $value === '0' || $value === false) {
            return false;
        }

        throw $this->invalid($column, 'bukan boolean');
    }

    /**
     * Kolom yang diisi Laravel v1 (created_at dan sejenisnya) tersimpan UTC.
     */
    public function utcDateTime(string $column): ?CarbonImmutable
    {
        return $this->dateTime($column, 'UTC');
    }

    /**
     * Kolom jadwal yang diketik admin tersimpan sebagai jam dinding Makassar.
     */
    public function localDateTime(string $column): ?CarbonImmutable
    {
        return $this->dateTime($column, self::LOCAL_ZONE);
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        $out = [];
        foreach (get_object_vars($this->row) as $column => $value) {
            if (!is_string($column)) {
                throw $this->invalid('*', 'nama kolom bukan teks');
            }
            if ($value !== null && !is_scalar($value)) {
                throw $this->invalid($column, 'bukan nilai skalar');
            }
            $out[$column] = $value;
        }

        return $out;
    }

    private function dateTime(string $column, string $zone): ?CarbonImmutable
    {
        $value = $this->nullableString($column);
        // MariaDB v1 menyimpan tanggal nol sebagai "tidak ada".
        if ($value === null || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, $zone)->setTimezone(date_default_timezone_get());
        } catch (Throwable) {
            throw $this->invalid($column, 'bukan tanggal');
        }
    }

    private function raw(string $column): mixed
    {
        if (!$this->has($column)) {
            throw $this->invalid($column, 'kolom tidak ada');
        }

        return $this->row->{$column};
    }

    private function invalid(string $column, string $reason): InvalidLegacyValue
    {
        $id = property_exists($this->row, 'id') && (is_int($this->row->id) || is_string($this->row->id))
            ? $this->row->id
            : '?';

        return InvalidLegacyValue::in($this->table, $id, $column, $reason);
    }
}
