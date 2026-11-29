<?php

namespace App\LegacyMigration\Files;

use App\LegacyMigration\Exceptions\InvalidStorageRoot;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\MigrationReport;
use App\Support\PrivateUploadDisk;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Menyalin file yang dirujuk baris v1 dari salinan storage v1 (hanya dibaca) ke disk privat v2
 * di bawah legacy/, dengan manifest SHA-256 (desain §6.5). Jalur datang dari database v1 dan
 * isinya tidak tepercaya, jadi laporan tidak pernah memuat jalur atau isi file.
 *
 * Dua bentuk jalur v1: `private/...` (disk privat v1, nama aman) dan `books/<waktu>_<nama asli>` (disk public v1,
 * nama bebas, B33) yang dibaca dari `<root>/public/books/` dan disimpan dengan nama aman berawalan id baris.
 */
final class LegacyFiles
{
    private const PATH = '#\Aprivate/(?:[A-Za-z0-9._-]+/)*[A-Za-z0-9._-]+\z#';

    /** Satu segmen nama, tanpa pemisah, karakter kontrol, maupun UTF-8 rusak (`u` menolaknya). */
    private const BOOK_PATH = '#\Abooks/([^/\x00-\x1F\x7F]+)\z#u';

    private const MAX_SAFE_NAME = 150;

    private const INVALID_PATH = 'path tidak sah';

    public function __construct(
        private readonly string $sourceRoot,
        private readonly Filesystem $disk,
        private readonly MigrationReport $report,
        private readonly string $diskName = PrivateUploadDisk::NAME,
        private readonly string $prefix = 'legacy/',
    ) {}

    /**
     * Salinan dengan sumber dan laporan yang sama, menulis ke disk lain di bawah awalan sendiri.
     */
    public function onDisk(string $diskName, string $prefix): self
    {
        return new self($this->sourceRoot, Storage::disk($diskName), $this->report, $diskName, $prefix);
    }

    public static function fromConfig(MigrationReport $report): self
    {
        $root = config('legacy.storage_path');
        if (!is_string($root) || $root === '' || !is_dir($root) || !is_readable($root)) {
            throw InvalidStorageRoot::notReadable();
        }

        return new self($root, Storage::disk(PrivateUploadDisk::NAME), $report);
    }

    /**
     * @return string|null jalur file di disk tujuan (legacy/...), atau null bila kolomnya kosong atau file tidak disalin
     */
    public function import(string $step, LegacyRow $row, string $column, FileRule $rule): ?string
    {
        return $this->importFile($step, $row, $column, $rule)?->path;
    }

    /**
     * @return ImportedFile|null salinan di disk tujuan, atau null bila kolomnya kosong atau file tidak disalin
     */
    public function importFile(string $step, LegacyRow $row, string $column, FileRule $rule): ?ImportedFile
    {
        $path = $row->nullableString($column);
        if ($path === null || $path === '') {
            return null;
        }

        $location = $this->resolve($row, $path);
        $check = $location === null ? FileCheck::rejected(self::INVALID_PATH) : $this->locate($location['source'])->judgedBy($rule, strtolower(pathinfo($path, PATHINFO_EXTENSION)));
        if ($location === null || !$check->isUsable()) {
            $this->report->add(new Finding($step, $check->findingCode(), $row->table(), $row->id(), "{$column}: {$check->reason}"));
            $this->record($row, $column, [
                'source_path' => $this->storable($path),
                'status' => $check->status,
                'reason' => $check->reason,
            ]);

            return null;
        }

        $target = $location['target'];
        $this->record($row, $column, [
            'source_path' => $path,
            'target_path' => $target,
            'size' => $check->bytes,
            'sha256' => $this->copy($check->source, $target),
            'status' => $check->status,
        ]);

        return new ImportedFile($target, $check->bytes, strtolower(pathinfo($path, PATHINFO_EXTENSION)));
    }

    /**
     * @return array{source: string, target: string}|null null bila bentuk jalurnya tidak sah
     */
    private function resolve(LegacyRow $row, string $path): ?array
    {
        $root = rtrim($this->sourceRoot, '/');
        if (preg_match(self::PATH, $path) === 1 && array_intersect(explode('/', $path), ['.', '..']) === []) {
            return ['source' => $root.'/'.$path, 'target' => $this->prefix.substr($path, strlen('private/'))];
        }
        if (preg_match(self::BOOK_PATH, $path, $match) !== 1 || in_array($match[1], ['.', '..'], true)) {
            return null;
        }

        return ['source' => $root.'/public/'.$path, 'target' => $this->prefix.'books/'.$row->id().'-'.self::safeName($match[1])];
    }

    /**
     * Nama asli bebas menjadi nama aman; awalan id baris menjaga keunikan walau dua nama dibersihkan sama.
     */
    private static function safeName(string $name): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $safeExtension = preg_replace('/[^a-z0-9]+/', '', $extension) ?? '';
        $safeStem = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', $stem) ?? '', '.');
        $safeStem = substr($safeStem === '' ? 'file' : $safeStem, 0, self::MAX_SAFE_NAME);

        return $safeExtension === '' ? $safeStem : "{$safeStem}.{$safeExtension}";
    }

    /**
     * Symlink di storage v1 tidak boleh menunjuk ke luar root.
     */
    private function locate(string $candidate): FileCheck
    {
        $root = realpath($this->sourceRoot);
        $real = realpath($candidate);
        $bytes = $real === false ? false : filesize($real);
        if ($real === false || $bytes === false || !is_file($real)) {
            return FileCheck::missing();
        }
        if ($root === false || !str_starts_with($real, $root.'/')) {
            return FileCheck::rejected(self::INVALID_PATH);
        }

        return FileCheck::usable($real, $bytes);
    }

    /**
     * @param  array<string, int|string|null>  $values
     */
    private function record(LegacyRow $row, string $column, array $values): void
    {
        DB::table('legacy_files')->insert([
            'source_table' => $row->table(),
            'source_id' => $row->id(),
            'source_column' => $column,
            'target_disk' => $this->diskName,
            ...$values,
        ]);
    }

    /**
     * NUL dan UTF-8 rusak tidak bisa disimpan PostgreSQL; jalur yang ditolak bisa memuat keduanya.
     */
    private function storable(string $path): string
    {
        return mb_scrub(str_replace("\0", '', $path));
    }

    /**
     * @return string SHA-256 file sumber, sama dengan salinan di disk v2
     */
    private function copy(string $source, string $target): string
    {
        $checksum = hash_file('sha256', $source);
        $in = fopen($source, 'rb');
        if ($checksum === false || $in === false) {
            throw new RuntimeException('salinan legacy_files gagal dibaca');
        }

        try {
            $written = $this->disk->writeStream($target, $in);
        } finally {
            fclose($in);
        }
        if (!$written || $this->checksumOnDisk($target) !== $checksum) {
            throw new RuntimeException('salinan legacy_files tidak cocok');
        }

        return $checksum;
    }

    private function checksumOnDisk(string $target): ?string
    {
        $stream = $this->disk->readStream($target);
        if ($stream === null) {
            return null;
        }

        $context = hash_init('sha256');
        hash_update_stream($context, $stream);
        fclose($stream);

        return hash_final($context);
    }
}
