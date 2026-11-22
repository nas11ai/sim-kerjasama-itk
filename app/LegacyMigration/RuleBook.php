<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\InvalidRule;

/**
 * Keputusan per baris v1 (lewati atau perbaiki kolom bergeser) dari
 * database/legacy/rules.php. Perbaikan hanya memindah nilai dari kolom lain
 * atau mengosongkan kolom; nilai literal ditolak sehingga berkas yang ikut repo
 * tidak pernah memuat data pribadi.
 */
final class RuleBook
{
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

        $data = require $path;
        if (!is_array($data)) {
            throw InvalidRule::file('harus mengembalikan array');
        }

        return new self(self::parseSkip($data['skip'] ?? null), self::parseFix($data['fix'] ?? null));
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
    private static function parseSkip(mixed $section): array
    {
        if (!is_array($section)) {
            throw InvalidRule::file("bagian 'skip' harus array");
        }

        $out = [];
        foreach ($section as $table => $ids) {
            if (!is_string($table) || !is_array($ids)) {
                throw InvalidRule::file("bagian 'skip' salah bentuk");
            }
            foreach ($ids as $id => $reason) {
                if (!is_int($id) || !is_string($reason)) {
                    throw InvalidRule::at($table, is_int($id) ? $id : '?', '*', 'alasan skip harus teks dengan id bilangan bulat');
                }
                $out[$table][$id] = $reason;
            }
        }

        return $out;
    }

    /**
     * @return array<string, array<int, array<string, string|null>>>
     */
    private static function parseFix(mixed $section): array
    {
        if (!is_array($section)) {
            throw InvalidRule::file("bagian 'fix' harus array");
        }

        $out = [];
        foreach ($section as $table => $ids) {
            if (!is_string($table) || !is_array($ids)) {
                throw InvalidRule::file("bagian 'fix' salah bentuk");
            }
            foreach ($ids as $id => $columns) {
                if (!is_int($id) || !is_array($columns)) {
                    throw InvalidRule::at($table, is_int($id) ? $id : '?', '*', 'perbaikan salah bentuk');
                }
                foreach ($columns as $target => $spec) {
                    if (!is_string($target)) {
                        throw InvalidRule::at($table, $id, '*', 'nama kolom harus teks');
                    }
                    $out[$table][$id][$target] = self::parseSource($table, $id, $target, $spec);
                }
            }
        }

        return $out;
    }

    private static function parseSource(string $table, int $id, string $target, mixed $spec): ?string
    {
        if ($spec === null) {
            return null;
        }
        if (is_array($spec) && count($spec) === 1 && isset($spec['from']) && is_string($spec['from'])) {
            return $spec['from'];
        }

        throw InvalidRule::at($table, $id, $target, "hanya ['from' => kolom] atau null yang boleh, bukan nilai literal");
    }
}
