<?php

use App\Data\View\Announcement\AnnouncementDetailData;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateAnnouncements;
use App\Models\Announcement;
use App\Models\User;
use App\Support\Announcement\AnnouncementHtml;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function migrateAnnouncementsFixture(): User
{
    Storage::fake('public');
    legacyFixture('posts', 'post_files', 'post_statuses', 'post_file_statuses');
    legacyInsert('post_statuses', [['id' => 1, 'nama' => ' Aktif '], ['id' => 2, 'nama' => 'Tidak Aktif']]);
    legacyInsert('post_file_statuses', [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Tidak Aktif']]);
    $user = User::factory()->create();
    app(IdMap::class)->record('users', 7, 'users', $user->id);

    return $user;
}

/**
 * @param  array<string, string|int|null>  $override
 */
function migrateAnnouncementsPost(int $id, array $override = []): void
{
    legacyInsert('posts', [[
        'id' => $id, 'user_id' => 7, 'post_status_id' => 1, 'judul' => 'Judul', 'isi' => '<p>a</p><script>x</script>',
        'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00', ...$override,
    ]]);
}

/**
 * @param  array<string, string|int|null>  $override
 */
function migrateAnnouncementsFile(int $id, int $postId, array $override = []): void
{
    legacyInsert('post_files', [[
        'id' => $id, 'post_id' => $postId, 'post_file_status_id' => 1, 'file_path' => "private/posts/{$id}.pdf",
        'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-02-01 03:00:00', ...$override,
    ]]);
}

function migrateAnnouncementsUtc(mixed $value): string
{
    return CarbonImmutable::parse((string) $value)->utc()->format('Y-m-d H:i:s');
}

function migrateAnnouncementsRun(?RuleBook $rules = null): MigrationContext
{
    $context = legacyContext(rules: $rules);
    (new MigrateAnnouncements)->run($context);

    return $context;
}

it('publishes an active v1 post as a public announcement', function () {
    $user = migrateAnnouncementsFixture();
    putLegacy('private/posts/1.pdf', '%PDF-1.4 abc');
    migrateAnnouncementsPost(3);
    migrateAnnouncementsFile(1, 3);

    migrateAnnouncementsRun();

    $row = DB::table('announcements')->first();
    expect($row->type)->toBe('public')
        ->and($row->created_by)->toBe($user->id)
        ->and($row->title)->toBe('Judul')
        ->and($row->content)->toBe(AnnouncementHtml::sanitize('<p>a</p><script>x</script>'))
        ->and($row->expired_at)->toBeNull()
        ->and(migrateAnnouncementsUtc($row->created_at))->toBe('2024-02-01 03:00:00')
        ->and(app(IdMap::class)->find('posts', 3, 'announcements'))->toBe($row->id)
        ->and(DB::table('announcement_roles')->count())->toBe(0);
});

it('lets a guest download the migrated attachment', function () {
    migrateAnnouncementsFixture();
    putLegacy('private/posts/1.pdf', '%PDF-1.4 abc');
    migrateAnnouncementsPost(3);
    migrateAnnouncementsFile(1, 3);

    migrateAnnouncementsRun();

    $file = DB::table('announcement_files')->first();
    $detail = AnnouncementDetailData::of(Announcement::query()->findOrFail($file->announcement_id), null);
    expect($detail->files[0]->url)->toBe(Storage::disk('public')->url($file->file_path))
        ->and(Storage::disk('public')->exists($file->file_path))->toBeTrue()
        ->and($file->file_name)->toBe('Lampiran 1.pdf')
        ->and($file->mime_type)->toBe('application/pdf')
        ->and($file->file_size)->toBe(strlen('%PDF-1.4 abc'))
        ->and($file->file_path)->toStartWith('announcements/legacy/')
        ->and(DB::table('legacy_files')->value('target_disk'))->toBe('public');
});

it('hides posts that v1 did not show', function () {
    migrateAnnouncementsFixture();
    putLegacy('private/posts/1.pdf', 'a');
    migrateAnnouncementsPost(3, ['post_status_id' => 2]);
    migrateAnnouncementsFile(1, 3);
    migrateAnnouncementsPost(4);
    migrateAnnouncementsPost(5, ['post_status_id' => 2, 'updated_at' => null]);
    migrateAnnouncementsPost(6);
    migrateAnnouncementsFile(2, 6, ['post_file_status_id' => 2]);

    $context = migrateAnnouncementsRun();

    $expired = DB::table('announcements')->orderBy('id')->pluck('expired_at')->all();
    expect(migrateAnnouncementsUtc($expired[0]))->toBe('2024-03-01 03:00:00')
        ->and(migrateAnnouncementsUtc($expired[1]))->toBe('2024-03-01 03:00:00')
        ->and(migrateAnnouncementsUtc($expired[2]))->toBe('2024-02-01 03:00:00')
        ->and(migrateAnnouncementsUtc($expired[3]))->toBe('2024-03-01 03:00:00')
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([3, 4, 5, 6]);
});

it('does not hide a post whose active file failed to copy', function () {
    migrateAnnouncementsFixture();
    migrateAnnouncementsPost(3);
    migrateAnnouncementsFile(1, 3);

    $context = migrateAnnouncementsRun();

    expect(DB::table('announcements')->value('expired_at'))->toBeNull()
        ->and(DB::table('announcement_files')->count())->toBe(0)
        ->and(ids($context->report, FindingCode::MissingFile))->toBe([1]);
});

it('drops inactive attachments', function () {
    migrateAnnouncementsFixture();
    putLegacy('private/posts/1.pdf', 'a');
    migrateAnnouncementsPost(3);
    migrateAnnouncementsFile(1, 3, ['post_file_status_id' => 2]);

    $context = migrateAnnouncementsRun();

    expect(DB::table('announcement_files')->count())->toBe(0)
        ->and(ids($context->report, FindingCode::InactiveRow))->toBe([1]);
});

it('reports posts of unmigrated authors', function () {
    migrateAnnouncementsFixture();
    migrateAnnouncementsPost(3, ['user_id' => 99]);

    $context = migrateAnnouncementsRun();

    expect(DB::table('announcements')->count())->toBe(0)
        ->and(ids($context->report, FindingCode::OrphanReference))->toBe([3]);
});

it('numbers attachments per announcement and counts rows', function () {
    migrateAnnouncementsFixture();
    putLegacy('private/posts/1.pdf', 'a');
    putLegacy('private/posts/3.pdf', 'c');
    migrateAnnouncementsPost(3);
    migrateAnnouncementsFile(1, 3);
    migrateAnnouncementsFile(2, 3);
    migrateAnnouncementsFile(3, 3);

    $context = migrateAnnouncementsRun();

    $counts = json_decode($context->report->toJson(), true)['counts'];
    expect(DB::table('announcement_files')->orderBy('id')->pluck('file_name')->all())->toBe(['Lampiran 1.pdf', 'Lampiran 2.pdf'])
        ->and(array_map(static fn (array $c): array => [$c['source_table'], $c['source_rows'], $c['target_table'], $c['target_rows']], $counts))
        ->toBe([['posts', 1, 'announcements', 1], ['post_files', 3, 'announcement_files', 2]]);
});

it('reports active attachments of skipped or missing posts', function () {
    migrateAnnouncementsFixture();
    putLegacy('private/posts/1.pdf', 'a');
    migrateAnnouncementsPost(3, ['user_id' => 99]);
    migrateAnnouncementsFile(1, 3);
    migrateAnnouncementsFile(2, 77);
    migrateAnnouncementsFile(4, 0, ['post_id' => null]);

    $context = migrateAnnouncementsRun();

    expect(DB::table('announcement_files')->count())->toBe(0)
        ->and(array_map(static fn ($f): string => $f->reference(), $context->report->findingsOf(FindingCode::OrphanReference)))
        ->toBe(['post_files#4', 'posts#3', 'post_files#1', 'post_files#2']);
});

it('keeps a post with a blank title and reports it', function (?string $title) {
    migrateAnnouncementsFixture();
    migrateAnnouncementsPost(3, ['judul' => $title]);

    $context = migrateAnnouncementsRun();

    $invalid = $context->report->findingsOf(FindingCode::InvalidValue);
    expect(DB::table('announcements')->pluck('title')->all())->toBe([''])
        ->and(array_map(static fn ($finding): string => "{$finding->reference()}: {$finding->detail}", $invalid))->toBe(['posts#3: judul: kosong di v1']);
})->with(['spasi' => ['   '], 'null' => [null]]);

it('[B36] passes attachment rows through the skip and fix rules before reading them', function () {
    migrateAnnouncementsFixture();
    putLegacy('private/posts/1.pdf', 'a');
    putLegacy('private/posts/2.pdf', 'b');
    putLegacy('private/posts/3.pdf', 'c');
    migrateAnnouncementsPost(3);
    migrateAnnouncementsFile(1, 3);
    migrateAnnouncementsFile(2, 3, ['post_file_status_id' => 2]);
    migrateAnnouncementsFile(3, 3);

    $context = migrateAnnouncementsRun(RuleBook::fromArray([
        'skip' => ['post_files' => [1 => 'uji']],
        'fix' => ['post_files' => [2 => ['post_file_status_id' => ['from' => 'post_id']], 3 => ['post_id' => null]]],
    ]));

    $reference = static fn (FindingCode $code): array => array_map(static fn ($f): string => $f->reference(), $context->report->findingsOf($code));
    expect(DB::table('announcement_files')->pluck('file_name')->all())->toBe([])
        ->and($reference(FindingCode::SkippedByRule))->toBe(['post_files#1'])
        ->and($reference(FindingCode::InactiveRow))->toBe(['post_files#2'])
        ->and($reference(FindingCode::OrphanReference))->toBe(['post_files#3']);
});

it('[B36] falls back to application/octet-stream when the attachment type cannot be detected', function () {
    migrateAnnouncementsFixture();
    putLegacy('private/posts/catatan', '');
    migrateAnnouncementsPost(3);
    migrateAnnouncementsFile(1, 3, ['file_path' => 'private/posts/catatan']);

    migrateAnnouncementsRun();

    $file = DB::table('announcement_files')->first();
    expect($file->mime_type)->toBe('application/octet-stream')
        ->and($file->file_name)->toBe('Lampiran 1');
});
