<?php

namespace App\LegacyMigration\Outputs\Mappers;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\MappedOutput;
use App\LegacyMigration\Outputs\OutputMapper;
use App\LegacyMigration\Outputs\OutputReader;

/**
 * books v1 menjadi book; penerbit dan ISBN tidak punya kolom sumber.
 */
final class BookMapper implements OutputMapper
{
    private const SOURCES = ['title' => 'judul_buku', 'year' => 'tanggal'];

    public function table(): string
    {
        return 'books';
    }

    public function outputType(): string
    {
        return 'book';
    }

    public function fileLabel(): string
    {
        return 'Buku';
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
        return ['publisher', 'isbn'];
    }

    public function map(LegacyRow $row): MappedOutput
    {
        $read = new OutputReader($row);

        return $read->output('book', ['title' => $read->text('judul_buku'), 'year' => $read->yearOfDate('tanggal')], self::SOURCES);
    }
}
