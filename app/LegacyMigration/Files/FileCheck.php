<?php

namespace App\LegacyMigration\Files;

use App\LegacyMigration\Report\FindingCode;

/**
 * Hasil pemeriksaan satu file v1 sebelum disalin. Alasan hanya teks tetap tanpa nilai sumber.
 */
final readonly class FileCheck
{
    public const COPIED = 'copied';

    public const MISSING = 'missing';

    public const REJECTED = 'rejected';

    private function __construct(
        public string $status,
        public ?string $reason,
        public string $source,
        public int $bytes,
    ) {}

    public static function usable(string $source, int $bytes): self
    {
        return new self(self::COPIED, null, $source, $bytes);
    }

    public static function missing(): self
    {
        return new self(self::MISSING, 'file tidak ditemukan', '', 0);
    }

    public static function rejected(string $reason): self
    {
        return new self(self::REJECTED, $reason, '', 0);
    }

    public function isUsable(): bool
    {
        return $this->status === self::COPIED;
    }

    public function judgedBy(FileRule $rule, string $extension): self
    {
        $reason = $this->isUsable() ? $rule->rejection($extension, $this->bytes, $this->source) : null;

        return $reason === null ? $this : self::rejected($reason);
    }

    public function findingCode(): FindingCode
    {
        return $this->status === self::MISSING ? FindingCode::MissingFile : FindingCode::RejectedFile;
    }
}
