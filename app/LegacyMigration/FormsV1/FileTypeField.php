<?php

namespace App\LegacyMigration\FormsV1;

/**
 * Satu jenis file tambahan v1 yang akan menjadi field file di Form monev.
 */
final readonly class FileTypeField
{
    public function __construct(
        public int $fileTypeId,
        public string $label,
        public bool $isUrl,
        public ?int $percent,
    ) {}
}
