<?php

namespace App\LegacyMigration\Announcements;

use App\LegacyMigration\Files\DocumentRule;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\Services\Announcement\AnnouncementFileStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menyalin satu lampiran post v1 ke disk publik v2 (tempat AnnouncementDetailData membangun URL tamu) dan
 * menulis announcement_files. File yang tidak tersalin tidak membuat baris; laporannya dicatat LegacyFiles.
 */
final class PostFiles
{
    private const PREFIX = 'announcements/legacy/';

    public function __construct(private readonly MigrationContext $context, private readonly string $step) {}

    public function attach(LegacyRow $file, int $announcementId, int $n): bool
    {
        $files = $this->context->files->onDisk(AnnouncementFileStore::DISK, self::PREFIX);
        $imported = $files->importFile($this->step, $file, 'file_path', new DocumentRule);
        if ($imported === null) {
            return false;
        }
        $mime = Storage::disk(AnnouncementFileStore::DISK)->mimeType($imported->path);
        DB::table('announcement_files')->insert([
            'announcement_id' => $announcementId,
            'file_name' => "Lampiran {$n}".($imported->extension === '' ? '' : ".{$imported->extension}"),
            'file_path' => $imported->path,
            'mime_type' => $mime === false ? 'application/octet-stream' : $mime,
            'file_size' => $imported->bytes,
            'created_at' => $file->utcDateTime('created_at'),
            'updated_at' => $file->utcDateTime('updated_at'),
        ]);

        return true;
    }
}
