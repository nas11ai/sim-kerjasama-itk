<?php

namespace App\LegacyMigration\Files;

/**
 * Hasil menyalin satu file v1: jalur di disk tujuan, ukuran salinan, dan ekstensi huruf kecil tanpa titik.
 */
final readonly class ImportedFile
{
    public function __construct(
        public string $path,
        public int $bytes,
        public string $extension,
    ) {}
}
