<?php

namespace App\LegacyMigration\Outputs\Mappers;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\MappedOutput;
use App\LegacyMigration\Outputs\OutputMapper;
use App\LegacyMigration\Outputs\OutputReader;

/**
 * pks v1 menjadi pks; BR-RO-03 tanggal selesai kosong berarti kerja sama masih berjalan.
 */
final class PksMapper implements OutputMapper
{
    private const SOURCES = [
        'title' => 'judul_pks', 'involved_parties' => 'pihak_terlibat', 'start_date' => 'tanggal_mulai', 'end_date' => 'tanggal_selesai',
        'description' => 'deskripsi',
    ];

    public function table(): string
    {
        return 'pks';
    }

    public function outputType(): string
    {
        return 'pks';
    }

    public function fileLabel(): string
    {
        return 'PKS';
    }

    public function fileColumn(): string
    {
        return 'file_path';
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

        return $read->output('pks', [
            'title' => $read->text('judul_pks'), 'involved_parties' => $read->text('pihak_terlibat'),
            'start_date' => $read->date('tanggal_mulai'), 'end_date' => $read->date('tanggal_selesai'),
            'description' => $read->text('deskripsi'),
        ], self::SOURCES);
    }
}
