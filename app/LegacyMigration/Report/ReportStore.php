<?php

namespace App\LegacyMigration\Report;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Menulis laporan sebagai .md dan .json. Tanpa $basePath: disk `local` di
 * `legacy-migration/{kind}-{Ymd-His}`. Dengan $basePath (opsi --report): path itu
 * tanpa ekstensi, lalu ditambah `.md` dan `.json`.
 */
final class ReportStore
{
    private const DISK = 'local';

    private const DIRECTORY = 'legacy-migration';

    /**
     * @return array{0: string, 1: string} path markdown dan path json
     */
    public function write(MigrationReport $report, string $kind, ?string $basePath = null): array
    {
        if ($basePath !== null) {
            return $this->writeToPath($report, $basePath);
        }

        $name = self::DIRECTORY.'/'.$kind.'-'.now()->format('Ymd-His');
        $disk = Storage::disk(self::DISK);
        $disk->put($name.'.md', $report->toMarkdown());
        $disk->put($name.'.json', $report->toJson());

        return [$disk->path($name.'.md'), $disk->path($name.'.json')];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function writeToPath(MigrationReport $report, string $basePath): array
    {
        File::ensureDirectoryExists(dirname($basePath));
        File::put($basePath.'.md', $report->toMarkdown());
        File::put($basePath.'.json', $report->toJson());

        return [$basePath.'.md', $basePath.'.json'];
    }
}
