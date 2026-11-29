<?php

namespace App\LegacyMigration\Outputs\Mappers;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\HasChildFiles;
use App\LegacyMigration\Outputs\MappedOutput;
use App\LegacyMigration\Outputs\OutputReader;

/**
 * prototypes v1 menjadi prototype; jenis v1 ("Produk Inovasi" dan sejenisnya) tidak berpadanan dengan perangkat
 * keras atau lunak, jadi semuanya `other`.
 */
final class PrototypeMapper implements HasChildFiles
{
    private const SOURCES = ['name' => 'judul_penelitian', 'description' => 'deskripsi'];

    public function table(): string
    {
        return 'prototypes';
    }

    public function outputType(): string
    {
        return 'prototype';
    }

    public function fileLabel(): string
    {
        return 'Prototipe';
    }

    public function fileColumn(): ?string
    {
        return null;
    }

    public function fileTable(): string
    {
        return 'prototype_files';
    }

    public function fileParentColumn(): string
    {
        return 'prototype_id';
    }

    public function sourceColumns(): array
    {
        return self::SOURCES;
    }

    public function unsourcedKeys(): array
    {
        return [];
    }

    public function map(LegacyRow $row): MappedOutput
    {
        $read = new OutputReader($row);

        return $read->output('prototype', [
            'name' => $read->text('judul_penelitian'), 'prototype_type' => 'other', 'description' => $read->text('deskripsi'),
        ], self::SOURCES);
    }
}
