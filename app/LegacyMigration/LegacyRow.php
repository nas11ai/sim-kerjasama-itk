<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Satu-satunya cara membaca nilai dari baris v1. MariaDB mengembalikan angka
 * sebagai string dan SQLite (fixture) sebagai int: pembungkus ini menyamakan
 * keduanya dan gagal keras, tanpa menyebut nilai, bila bentuknya tidak sesuai.
 */
final class LegacyRow
{
    /** Zona jam dinding kolom jadwal v1 dan berkas tanggal pemilik. */
    public const LOCAL_ZONE = 'Asia/Makassar';

    private const DATE = 'Y-m-d';

    private const DATE_TIME_MICRO = 'Y-m-d H:i:s.u';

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
        // Nol di depan dibuang supaya angka bisa dibandingkan balik dengan hasil konversinya.
        if (is_string($value) && preg_match('/\A(-?)0*(\d+)\z/', $value, $match) === 1) {
            return $this->exactInt($column, $match[2] === '0' ? '0' : $match[1].$match[2]);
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
        foreach (array_keys(get_object_vars($this->row)) as $column) {
            if (!is_string($column)) {
                throw $this->invalid('*', 'nama kolom bukan teks');
            }
            $out[$column] = $this->raw($column);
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

        // Format persis dan dicek balik: parser longgar mengubah '2024-02-30' jadi 1 Maret
        // dan menerima 'next monday'. B29 f: DATETIME(n) berpecahan 1..6 digit dan pemisah ISO `T`
        // dinormalkan dulu ke bentuk kanonik; selain itu (zona waktu, titik kosong) tetap ditolak.
        $canonical = self::canonicalDateTime($value);
        $format = str_contains($canonical, ' ') ? self::DATE_TIME_MICRO : self::DATE;
        $parsed = DateTimeImmutable::createFromFormat('!'.$format, $canonical, new DateTimeZone($zone));
        if ($parsed === false || $parsed->format($format) !== $canonical) {
            throw $this->invalid($column, 'bukan tanggal');
        }

        return CarbonImmutable::instance($parsed)->setTimezone(date_default_timezone_get());
    }

    /**
     * 'Y-m-d H:i:s[.f]' atau 'Y-m-d\\TH:i:s[.f]' menjadi 'Y-m-d H:i:s.uuuuuu'; teks lain dikembalikan apa adanya supaya
     * pemeriksaan balik menolaknya.
     */
    private static function canonicalDateTime(string $value): string
    {
        if (preg_match('/\A(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?\z/', $value, $match) !== 1) {
            return $value;
        }

        return "{$match[1]} {$match[2]}.".str_pad($match[3] ?? '', 6, '0');
    }

    /**
     * $digits sudah kanonik (tanpa nol di depan). Konversi yang tidak bisa
     * dibalik berarti angkanya melewati batas int.
     */
    private function exactInt(string $column, string $digits): int
    {
        $int = (int) $digits;
        if ((string) $int !== $digits) {
            throw $this->invalid($column, 'di luar jangkauan bilangan bulat');
        }

        return $int;
    }

    private function raw(string $column): int|float|string|bool|null
    {
        if (!$this->has($column)) {
            throw $this->invalid($column, 'kolom tidak ada');
        }
        $value = $this->row->{$column};
        if ($value !== null && !is_scalar($value)) {
            throw $this->invalid($column, 'bukan nilai skalar');
        }

        return $value;
    }

    private function invalid(string $column, string $reason): InvalidLegacyValue
    {
        $id = property_exists($this->row, 'id') && (is_int($this->row->id) || is_string($this->row->id))
            ? $this->row->id
            : '?';

        return InvalidLegacyValue::in($this->table, $id, $column, $reason);
    }
}
