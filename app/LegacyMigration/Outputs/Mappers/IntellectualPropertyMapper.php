<?php

namespace App\LegacyMigration\Outputs\Mappers;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\HasChildFiles;
use App\LegacyMigration\Outputs\MappedOutput;
use App\LegacyMigration\Outputs\OutputReader;

/**
 * intellectual_properties v1 menjadi ip; jenis dari nama pada intellectual_property_types v1. Nomor dan status
 * pendaftaran tidak punya kolom sumber.
 */
final class IntellectualPropertyMapper implements HasChildFiles
{
    private const SOURCES = ['title' => 'judul_penelitian', 'ip_type' => 'intellectual_property_type_id', 'registration_date' => 'tanggal'];

    private const TYPES = [
        'Hak Cipta' => 'copyright', 'Paten Sederhana' => 'simple_patent', 'Paten (Biasa)' => 'patent',
        'Desain Industri' => 'industrial_design', 'Merk' => 'trademark',
    ];

    /**
     * @param  array<int, string>  $typeNames  id intellectual_property_types v1 => nama (sudah di-trim)
     */
    public function __construct(private readonly array $typeNames = []) {}

    public function table(): string
    {
        return 'intellectual_properties';
    }

    public function outputType(): string
    {
        return 'ip';
    }

    public function fileLabel(): string
    {
        return 'HKI';
    }

    public function fileColumn(): ?string
    {
        return null;
    }

    public function fileTable(): string
    {
        return 'intellectual_property_files';
    }

    public function fileParentColumn(): string
    {
        return 'intellectual_property_id';
    }

    public function sourceColumns(): array
    {
        return self::SOURCES;
    }

    public function unsourcedKeys(): array
    {
        return ['registration_number', 'status'];
    }

    public function map(LegacyRow $row): MappedOutput
    {
        $read = new OutputReader($row);
        $typeId = $row->nullableInt('intellectual_property_type_id');
        $name = $typeId === null ? '' : ($this->typeNames[$typeId] ?? '');

        return $read->output('ip', [
            'title' => $read->text('judul_penelitian'),
            'ip_type' => $read->choice('intellectual_property_type_id', self::TYPES[$name] ?? null),
            'registration_date' => $read->date('tanggal'),
        ], self::SOURCES);
    }
}
