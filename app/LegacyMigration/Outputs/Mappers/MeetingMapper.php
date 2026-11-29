<?php

namespace App\LegacyMigration\Outputs\Mappers;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\MappedOutput;
use App\LegacyMigration\Outputs\OutputMapper;
use App\LegacyMigration\Outputs\OutputReader;

/**
 * meeting_histories v1 menjadi meeting; jenis pertemuan tidak dipetakan (keputusan builder 3).
 */
final class MeetingMapper implements OutputMapper
{
    public function table(): string
    {
        return 'meeting_histories';
    }

    public function outputType(): string
    {
        return 'meeting';
    }

    public function fileLabel(): string
    {
        return 'Seminar';
    }

    public function fileColumn(): string
    {
        return 'file_path_bukti';
    }

    public function unsourcedKeys(): array
    {
        return ['meeting_type'];
    }

    public function map(LegacyRow $row): MappedOutput
    {
        $read = new OutputReader($row);

        return $read->output('meeting', [
            'title' => $read->text('judul'), 'year' => $read->year('tahun'), 'description' => $read->text('abstrak'),
        ]);
    }
}
