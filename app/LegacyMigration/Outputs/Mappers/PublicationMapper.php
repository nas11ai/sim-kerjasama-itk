<?php

namespace App\LegacyMigration\Outputs\Mappers;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\MappedOutput;
use App\LegacyMigration\Outputs\OutputMapper;
use App\LegacyMigration\Outputs\OutputReader;

/**
 * publication_histories v1 menjadi article; tipe jurnal dari nama pada journal_types v1.
 */
final class PublicationMapper implements OutputMapper
{
    private const SOURCES = ['title' => 'judul', 'journal_name' => 'nama_jurnal', 'journal_type' => 'journal_type_id', 'year' => 'tahun', 'url' => 'url'];

    // Nama seperti di dump v1 (keputusan builder MIG-5 butir 3).
    private const JOURNAL_TYPES = ['Jurnal Internasional' => 'international', 'Jurnal Nasional' => 'national'];

    /**
     * @param  array<int, string>  $journalTypes  id journal_types v1 => nama (sudah di-trim)
     */
    public function __construct(private readonly array $journalTypes = []) {}

    public function table(): string
    {
        return 'publication_histories';
    }

    public function outputType(): string
    {
        return 'article';
    }

    public function fileLabel(): string
    {
        return 'Artikel';
    }

    public function fileColumn(): string
    {
        return 'file_path_bukti';
    }

    public function sourceColumns(): array
    {
        return self::SOURCES;
    }

    public function unsourcedKeys(): array
    {
        return ['doi'];
    }

    public function map(LegacyRow $row): MappedOutput
    {
        $read = new OutputReader($row);
        $typeId = $row->nullableInt('journal_type_id');
        $name = $typeId === null ? '' : ($this->journalTypes[$typeId] ?? '');

        return $read->output('article', [
            'title' => $read->text('judul'), 'journal_name' => $read->text('nama_jurnal'),
            'journal_type' => $read->choice('journal_type_id', self::JOURNAL_TYPES[$name] ?? null),
            'year' => $read->year('tahun'), 'url' => $read->url('url'),
        ], self::SOURCES);
    }
}
