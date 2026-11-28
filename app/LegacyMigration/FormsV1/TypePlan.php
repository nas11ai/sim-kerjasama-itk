<?php

namespace App\LegacyMigration\FormsV1;

use Carbon\CarbonImmutable;

/**
 * Bahan satu jenis pengajuan v1 untuk langkah form-v1: pemakaian monev dan file, akses Form Unggah Luaran bersama,
 * dan jangkar waktu (BR-FE-11).
 */
final readonly class TypePlan
{
    public function __construct(
        public int $typeId,
        public string $name,
        public TypeUsage $usage,
        public int $outputAccess,
        public CarbonImmutable $at,
    ) {}
}
