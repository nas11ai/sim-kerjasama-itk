<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;

/**
 * Satu baris users v1 dengan nama status dan profilnya. Status null berarti pendaftar
 * yang belum verifikasi; status teks kosong berarti id status tidak ada di user_statuses.
 */
final readonly class UserAccount
{
    /**
     * @param  array{id: int, nama: string}|null  $profile
     */
    public function __construct(
        public LegacyRow $row,
        public ?string $status,
        public ?array $profile,
    ) {}

    public function isRegistrant(): bool
    {
        return $this->status === null;
    }
}
