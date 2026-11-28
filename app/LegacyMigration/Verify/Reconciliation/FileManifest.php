<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\Files\FileCheck;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Desain §6.7 — setiap file `copied` di manifest masih ada di disk tujuannya dengan ukuran dan SHA-256 yang sama.
 * Detail hanya kolom sumber dan jenis selisihnya; path tidak ikut karena bisa memuat nama orang.
 */
final class FileManifest implements VerifyCheck
{
    public const NAME = 'rekonsiliasi-file';

    /** @var array<string, int> status manifest => jumlah baris */
    private array $rows = [];

    /** @var array<string, int> status manifest => file yang cocok di disk */
    private array $matched = [];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        [$this->rows, $this->matched] = [[], []];
        DB::table('legacy_files')->orderBy('id')->chunkById(ChunkedCopy::BATCH, function (Collection $chunk) use ($c): void {
            foreach ($chunk as $raw) {
                $this->tally($c, LegacyRow::of('legacy_files', $raw));
            }
        });
        ksort($this->rows);
        foreach ($this->rows as $status => $rows) {
            $c->report->count(new RowCount(self::NAME, "legacy_files ({$status})", $rows, 'file cocok di disk', $this->matched[$status] ?? 0));
        }
    }

    private function tally(VerifyContext $c, LegacyRow $row): void
    {
        $status = $row->string('status');
        $this->rows[$status] = ($this->rows[$status] ?? 0) + 1;
        if ($status !== FileCheck::COPIED) {
            return;
        }
        $problem = $this->problem($row);
        if ($problem === null) {
            $this->matched[$status] = ($this->matched[$status] ?? 0) + 1;

            return;
        }
        $c->report->add(new Finding(self::NAME, FindingCode::UnexplainedDifference, $row->string('source_table'), $row->int('source_id'), "{$row->string('source_column')}: {$problem}"));
    }

    private function problem(LegacyRow $row): ?string
    {
        $diskName = $row->string('target_disk');
        $disk = Storage::disk($diskName);
        $path = $row->string('target_path');
        if (!$disk->exists($path)) {
            return "file tidak ada di disk {$diskName}";
        }
        if ($disk->size($path) !== $row->int('size')) {
            return 'ukuran berbeda dengan manifest';
        }

        return self::sha256($disk, $path) === $row->string('sha256') ? null : 'checksum berbeda dengan manifest';
    }

    private static function sha256(Filesystem $disk, string $path): ?string
    {
        $handle = $disk->readStream($path);
        if (!is_resource($handle)) {
            return null;
        }
        $digest = hash_init('sha256');
        hash_update_stream($digest, $handle);
        fclose($handle);

        return hash_final($digest);
    }
}
