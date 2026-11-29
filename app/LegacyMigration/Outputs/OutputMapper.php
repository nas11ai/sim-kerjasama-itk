<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\LegacyRow;

/**
 * Aturan satu tabel luaran v1: tipe v2, label nama file, kolom file, dan pemetaan baris.
 */
interface OutputMapper
{
    public function table(): string;

    public function outputType(): string;

    /** Bagian nama file "Bukti {label} {n}.{ext}". */
    public function fileLabel(): string;

    /** Kolom file pada tabel itu sendiri, null bila tabel tidak punya (file ada di tabel anak). */
    public function fileColumn(): ?string;

    /**
     * Kunci spesifikasi v2 yang tidak punya kolom sumber v1, jadi selalu kosong (keputusan builder MIG-5 butir 3).
     *
     * @return list<string>
     */
    public function unsourcedKeys(): array;

    /**
     * Kolom v1 di balik tiap kunci bersumber; isian wajib yang kolomnya kosong di v1 dilaporkan invalid_value.
     *
     * @return array<string, string> kunci metadata v2 => kolom v1
     */
    public function sourceColumns(): array;

    public function map(LegacyRow $row): MappedOutput;
}
