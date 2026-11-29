<?php

namespace App\LegacyMigration;

/**
 * Nilai berkas aturan yang bentuknya belum diperiksa: satu-satunya tempat nilai
 * tanpa tipe dari `require` hidup. Aksesornya menyempitkan, atau null bila bentuknya lain.
 */
final readonly class RuleValue
{
    public function __construct(private mixed $value) {}

    public function isNull(): bool
    {
        return $this->value === null;
    }

    public function string(): ?string
    {
        return is_string($this->value) ? $this->value : null;
    }

    /**
     * Hanya int PHP sungguhan; angka bertanda kutip ('5') ditolak supaya salah ketik di berkas aturan terlihat.
     */
    public function int(): ?int
    {
        return is_int($this->value) ? $this->value : null;
    }

    /**
     * @return array<array-key, self>|null null bila nilainya bukan array
     */
    public function entries(): ?array
    {
        if (!is_array($this->value)) {
            return null;
        }

        $entries = [];
        foreach ($this->value as $key => $child) {
            $entries[$key] = new self($child);
        }

        return $entries;
    }
}
