<?php

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\Mappers\ArticleMapper;
use App\LegacyMigration\Outputs\Mappers\BookMapper;
use App\LegacyMigration\Outputs\Mappers\IntellectualPropertyMapper;
use App\LegacyMigration\Outputs\Mappers\MeetingMapper;
use App\LegacyMigration\Outputs\Mappers\PksMapper;
use App\LegacyMigration\Outputs\Mappers\PrototypeMapper;
use App\LegacyMigration\Outputs\Mappers\PublicationMapper;
use App\LegacyMigration\Outputs\OutputMapper;

/**
 * Baris v1 yang semua kolom sumbernya terisi sah: kunci metadata yang tetap kosong hanyalah kunci tanpa kolom sumber.
 */
it('declares exactly the keys it always leaves empty', function (OutputMapper $mapper, array $row, array $unsourced) {
    $metadata = $mapper->map(LegacyRow::of($mapper->table(), (object) ['id' => 1, ...$row]))->metadata;

    expect(array_keys(array_filter($metadata, static fn (string|int|null $value): bool => $value === null)))->toBe($unsourced)
        ->and($mapper->unsourcedKeys())->toBe($unsourced);
})->with([
    'publication' => [new PublicationMapper([1 => 'Jurnal Nasional']),
        ['judul' => 'J', 'nama_jurnal' => 'N', 'journal_type_id' => 1, 'tahun' => '2024', 'url' => 'https://a.id'], ['doi']],
    'article' => [new ArticleMapper, ['judul' => 'J', 'url' => 'https://a.id', 'tanggal' => '2024-01-02'], ['journal_name', 'journal_type', 'doi']],
    'meeting' => [new MeetingMapper, ['judul' => 'J', 'tahun' => '2024', 'abstrak' => 'A'], ['meeting_type']],
    'book' => [new BookMapper, ['judul_buku' => 'J', 'tanggal' => '2024-01-02'], ['publisher', 'isbn']],
    'pks' => [new PksMapper, ['judul_pks' => 'J', 'pihak_terlibat' => 'P', 'tanggal_mulai' => '2024-01-02', 'tanggal_selesai' => '2024-02-03', 'deskripsi' => 'D'], []],
    'ip' => [new IntellectualPropertyMapper([1 => 'Hak Cipta']),
        ['judul_penelitian' => 'J', 'intellectual_property_type_id' => 1, 'tanggal' => '2024-01-02'], ['registration_number', 'status']],
    'prototype' => [new PrototypeMapper, ['judul_penelitian' => 'J', 'deskripsi' => 'D'], []],
]);
