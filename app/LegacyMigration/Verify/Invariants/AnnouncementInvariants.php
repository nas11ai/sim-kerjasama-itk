<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use App\Services\Announcement\AnnouncementFileStore;
use App\Support\Announcement\AnnouncementHtml;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pengumuman hasil migrasi (peta posts → announcements): isi sudah tersaring dan setiap lampirannya ada di disk.
 */
final class AnnouncementInvariants implements VerifyCheck
{
    public const NAME = 'invarian-pengumuman';

    private const TABLE = 'announcements';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $findings = new InvariantFindings($c, self::NAME);
        $this->contents($findings);
        $this->attachments($findings);
    }

    /**
     * K6 (fe-v2-design §4.7) — isi yang tampil lewat v-html harus sama dengan keluaran penyaringnya.
     */
    private function contents(InvariantFindings $findings): void
    {
        $rows = DB::table('legacy_id_maps as m')->join('announcements as a', 'a.id', '=', 'm.target_id')
            ->where('m.source_table', 'posts')->where('m.target_table', self::TABLE)->select(['a.id', 'a.content']);
        foreach ($rows->lazyById(MigratedScope::CHUNK, 'a.id', 'id') as $raw) {
            $row = LegacyRow::of(self::TABLE, $raw);
            $content = $row->nullableString('content') ?? '';
            if ($content !== AnnouncementHtml::sanitize($content)) {
                $findings->violation(self::TABLE, $row->id(), 'fe-v2 §4.7 (K6): isi berbeda dengan keluaran AnnouncementHtml::sanitize');
            }
        }
    }

    /**
     * Desain migrasi §6.5 dan keputusan builder MIG-5 butir 8 — lampiran disalin ke disk publik; baris tanpa file di sana adalah tautan mati.
     */
    private function attachments(InvariantFindings $findings): void
    {
        $disk = Storage::disk(AnnouncementFileStore::DISK);
        $rows = DB::table('legacy_id_maps as m')->join('announcement_files as f', 'f.announcement_id', '=', 'm.target_id')
            ->where('m.source_table', 'posts')->where('m.target_table', self::TABLE)->select(['f.id', 'f.announcement_id', 'f.file_path']);
        foreach ($rows->lazyById(MigratedScope::CHUNK, 'f.id', 'id') as $raw) {
            $row = LegacyRow::of('announcement_files', $raw);
            if (!$disk->exists($row->string('file_path'))) {
                $detail = "desain migrasi §6.5, keputusan builder MIG-5 butir 8: lampiran announcement_files#{$row->id()} tidak ada di disk ".AnnouncementFileStore::DISK;
                $findings->violation(self::TABLE, $row->int('announcement_id'), $detail);
            }
        }
    }
}
