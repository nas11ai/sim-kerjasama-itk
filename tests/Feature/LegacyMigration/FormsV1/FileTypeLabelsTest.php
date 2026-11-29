<?php

use App\LegacyMigration\FormsV1\FileTypeLabels;
use App\LegacyMigration\LegacyRow;

it('keeps file type labels apart when trimmed names repeat', function () {
    $rows = [
        LegacyRow::of('file_types', (object) ['id' => 3, 'nama' => ' Logbook ']),
        LegacyRow::of('file_types', (object) ['id' => 4, 'nama' => 'BAST']),
        LegacyRow::of('file_types', (object) ['id' => 9, 'nama' => 'Logbook']),
    ];

    expect(FileTypeLabels::of($rows))->toBe([3 => 'Logbook (v1 #3)', 4 => 'BAST', 9 => 'Logbook (v1 #9)']);
});
