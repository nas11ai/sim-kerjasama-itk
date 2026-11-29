<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Verify\Invariants\AnnouncementInvariants;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function announcementInvariantsAnnouncement(?int $postId, string $content): int
{
    $id = DB::table('announcements')->insertGetId([
        'title' => 'Pengumuman', 'content' => $content, 'type' => 'public', 'created_by' => User::factory()->create()->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    if ($postId !== null) {
        app(IdMap::class)->record('posts', $postId, 'announcements', $id);
    }

    return $id;
}

function announcementInvariantsFile(int $announcementId, string $path): int
{
    return DB::table('announcement_files')->insertGetId([
        'announcement_id' => $announcementId, 'file_name' => 'Lampiran 1.pdf', 'file_path' => $path, 'mime_type' => 'application/pdf',
        'file_size' => 4, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    Storage::fake('public');
});

it('flags unsanitised announcement content', function () {
    announcementInvariantsAnnouncement(1, '<p>Halo</p>');
    $raw = announcementInvariantsAnnouncement(2, '<p onclick="x()">Halo</p><script>x()</script>');
    announcementInvariantsAnnouncement(null, '<script>x()</script>');

    expect(verifyLines(legacyVerify(app(AnnouncementInvariants::class)), FindingCode::InvariantViolation))->toBe([
        "announcements#{$raw}: fe-v2 §4.7 (K6): isi berbeda dengan keluaran AnnouncementHtml::sanitize",
    ]);
});

it('flags attachments missing from the public disk', function () {
    $announcement = announcementInvariantsAnnouncement(3, '<p>Lampiran</p>');
    Storage::disk('public')->put('announcements/legacy/ada.pdf', '%PDF');
    announcementInvariantsFile($announcement, 'announcements/legacy/ada.pdf');
    $missing = announcementInvariantsFile($announcement, 'announcements/legacy/hilang.pdf');
    announcementInvariantsFile(announcementInvariantsAnnouncement(null, '<p>Baru</p>'), 'announcements/hilang.pdf');

    expect(verifyLines(legacyVerify(app(AnnouncementInvariants::class)), FindingCode::InvariantViolation))->toBe([
        "announcements#{$announcement}: desain migrasi §6.5, keputusan builder MIG-5 butir 8: lampiran announcement_files#{$missing} tidak ada di disk public",
    ]);
});
