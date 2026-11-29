<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\InvalidRule;
use Generator;

/**
 * Keputusan per baris v1 (lewati atau perbaiki kolom bergeser) dari database/legacy/rules.php.
 * Perbaikan hanya memindah nilai dari kolom lain atau mengosongkan kolom; nilai literal
 * ditolak sehingga berkas yang ikut repo tidak pernah memuat data pribadi.
 */
final class RuleBook
{
    private const INVALID_SKIP = 'alasan skip harus teks dengan id bilangan bulat';

    private const INVALID_FIX = 'perbaikan salah bentuk';

    /**
     * @param  array<string, array<int, string>>  $skip
     * @param  array<string, array<int, array<string, string|null>>>  $fix  kolom tujuan => kolom asal (atau null)
     */
    private function __construct(
        private readonly array $skip,
        private readonly array $fix,
    ) {}

    public static function empty(): self
    {
        return new self([], []);
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw InvalidRule::file('berkas tidak ditemukan');
        }

        return self::fromValue(new RuleValue(require $path));
    }

    /**
     * @param  array<string, array<string, array<int, string|array<string, array<string, string>|string|null>>>>  $sections  bagian 'skip' dan 'fix' seperti di rules.php
     */
    public static function fromArray(array $sections): self
    {
        return self::fromValue(new RuleValue($sections));
    }

    private static function fromValue(RuleValue $value): self
    {
        $sections = $value->entries() ?? throw InvalidRule::file('harus mengembalikan array');

        return new self(
            self::parseSkip($sections['skip'] ?? new RuleValue(null)),
            self::parseFix($sections['fix'] ?? new RuleValue(null)),
        );
    }

    public function skipReason(string $table, int $id): ?string
    {
        return $this->skip[$table][$id] ?? null;
    }

    public function apply(LegacyRow $row): LegacyRow
    {
        $rules = $this->fix[$row->table()][$row->id()] ?? null;
        if ($rules === null) {
            return $row;
        }

        $original = $row->toArray();
        $fixed = $original;
        foreach ($rules as $target => $source) {
            // Salah ketik nama kolom tujuan akan memindah nilai ke kolom yang tidak dibaca
            // langkah mana pun; mengubah id mengganti identitas baris.
            if ($target === 'id') {
                throw InvalidRule::at($row->table(), $row->id(), $target, 'kolom id tidak boleh diubah');
            }
            if (!array_key_exists($target, $original)) {
                throw InvalidRule::at($row->table(), $row->id(), $target, 'kolom tujuan tidak ada');
            }
            if ($source === null) {
                $fixed[$target] = null;

                continue;
            }
            if (!array_key_exists($source, $original)) {
                throw InvalidRule::at($row->table(), $row->id(), $source, 'kolom asal tidak ada');
            }
            $fixed[$target] = $original[$source];
        }

        return LegacyRow::of($row->table(), (object) $fixed);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function parseSkip(RuleValue $section): array
    {
        $out = [];
        foreach (self::rows($section, 'skip', self::INVALID_SKIP) as [$table, $id, $reason]) {
            $out[$table][$id] = $reason->string() ?? throw InvalidRule::at($table, $id, '*', self::INVALID_SKIP);
        }

        return $out;
    }

    /**
     * @return array<string, array<int, array<string, string|null>>>
     */
    private static function parseFix(RuleValue $section): array
    {
        $out = [];
        foreach (self::rows($section, 'fix', self::INVALID_FIX) as [$table, $id, $columns]) {
            $fix = self::parseColumns($table, $id, $columns);
            if ($fix !== []) {
                $out[$table][$id] = $fix;
            }
        }

        return $out;
    }

    /**
     * Baris satu bagian sebagai [tabel, id, isi], diperiksa sambil jalan supaya urutan
     * galatnya mengikuti urutan berkas; isinya diperiksa pemanggil.
     *
     * @return Generator<int, array{string, int, RuleValue}>
     */
    private static function rows(RuleValue $section, string $name, string $invalidRow): Generator
    {
        $tables = $section->entries() ?? throw InvalidRule::file("bagian '{$name}' harus array");
        foreach ($tables as $table => $ids) {
            $entries = $ids->entries();
            if (!is_string($table) || $entries === null) {
                throw InvalidRule::file("bagian '{$name}' salah bentuk");
            }
            foreach ($entries as $id => $body) {
                if (!is_int($id)) {
                    throw InvalidRule::at($table, '?', '*', $invalidRow);
                }
                yield [$table, $id, $body];
            }
        }
    }

    /**
     * @return array<string, string|null> kolom tujuan => kolom asal (atau null)
     */
    private static function parseColumns(string $table, int $id, RuleValue $columns): array
    {
        $specs = $columns->entries() ?? throw InvalidRule::at($table, $id, '*', self::INVALID_FIX);
        $out = [];
        foreach ($specs as $target => $spec) {
            if (!is_string($target)) {
                throw InvalidRule::at($table, $id, '*', 'nama kolom harus teks');
            }
            $out[$target] = self::parseSource($table, $id, $target, $spec);
        }

        return $out;
    }

    private static function parseSource(string $table, int $id, string $target, RuleValue $spec): ?string
    {
        if ($spec->isNull()) {
            return null;
        }
        $entries = $spec->entries() ?? [];
        $from = count($entries) === 1 && isset($entries['from']) ? $entries['from']->string() : null;

        return $from ?? throw InvalidRule::at($table, $id, $target, "hanya ['from' => kolom] atau null yang boleh, bukan nilai literal");
    }
}
