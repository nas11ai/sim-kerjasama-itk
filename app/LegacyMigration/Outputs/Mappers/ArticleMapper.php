<?php

namespace App\LegacyMigration\Outputs\Mappers;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\MappedOutput;
use App\LegacyMigration\Outputs\OutputMapper;
use App\LegacyMigration\Outputs\OutputReader;

/**
 * articles v1 menjadi article; nama jurnal dan tipe jurnal tidak punya kolom sumber.
 */
final class ArticleMapper implements OutputMapper
{
    private const SOURCES = ['title' => 'judul', 'url' => 'url', 'year' => 'tanggal'];

    public function table(): string
    {
        return 'articles';
    }

    public function outputType(): string
    {
        return 'article';
    }

    public function fileLabel(): string
    {
        return 'Artikel';
    }

    public function fileColumn(): ?string
    {
        return null;
    }

    public function sourceColumns(): array
    {
        return self::SOURCES;
    }

    public function unsourcedKeys(): array
    {
        return ['journal_name', 'journal_type', 'doi'];
    }

    public function map(LegacyRow $row): MappedOutput
    {
        $read = new OutputReader($row);

        return $read->output('article', [
            'title' => $read->text('judul'), 'url' => $read->url('url'), 'year' => $read->yearOfDate('tanggal'),
        ], self::SOURCES);
    }
}
