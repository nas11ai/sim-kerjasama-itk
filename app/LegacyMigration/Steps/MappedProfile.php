<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;

/**
 * Profil v1 yang penggunanya sudah terpetakan, sesudah perbaikan berkas aturan, dengan NIDN ternormalisasi.
 */
final readonly class MappedProfile
{
    public function __construct(
        public LegacyRow $row,
        public int $userId,
        public ?string $nidn,
    ) {}
}
