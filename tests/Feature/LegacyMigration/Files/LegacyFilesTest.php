<?php

use App\LegacyMigration\Exceptions\InvalidStorageRoot;
use App\LegacyMigration\Files\AvatarRule;
use App\LegacyMigration\Files\DocumentRule;
use App\LegacyMigration\Files\LegacyFiles;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->report = new MigrationReport);

function files(MigrationReport $report): LegacyFiles
{
    return new LegacyFiles(legacyStorage(), Storage::fake('local'), $report);
}

function avatarRow(?string $path): LegacyRow
{
    return LegacyRow::of('user_profiles', (object) ['id' => 9, 'avatar_file_path' => $path]);
}

it('copies a referenced avatar under legacy/ and records its checksum', function () {
    putLegacy('private/avatar/9/a.png', $png = pngBytes());

    expect(files($this->report)->import('profil', avatarRow('private/avatar/9/a.png'), 'avatar_file_path', new AvatarRule))
        ->toBe('legacy/avatar/9/a.png');

    Storage::disk('local')->assertExists('legacy/avatar/9/a.png');
    expect(DB::table('legacy_files')->first())
        ->status->toBe('copied')
        ->sha256->toBe(hash('sha256', $png))
        ->size->toBe(strlen($png))
        ->target_path->toBe('legacy/avatar/9/a.png')
        ->and($this->report->findings())->toBe([]);
});

it('returns null without a manifest row for an empty column', function (?string $path) {
    expect(files($this->report)->import('profil', avatarRow($path), 'avatar_file_path', new AvatarRule))->toBeNull()
        ->and(DB::table('legacy_files')->count())->toBe(0)
        ->and($this->report->findings())->toBe([]);
})->with([null, '']);

it('reports a missing file and returns null', function () {
    expect(files($this->report)->import('profil', avatarRow('private/avatar/9/hilang.png'), 'avatar_file_path', new AvatarRule))->toBeNull()
        ->and(DB::table('legacy_files')->first())->status->toBe('missing')->target_path->toBeNull()
        ->and(ids($this->report, FindingCode::MissingFile))->toBe([9])
        ->and($this->report->findingsOf(FindingCode::MissingFile)[0]->detail)->toBe('avatar_file_path: file tidak ditemukan');
});

it('rejects traversal and symlinks out of the root without reading them', function (string $path) {
    $outside = tempnam(sys_get_temp_dir(), 'legacy-outside-');
    file_put_contents($outside, pngBytes());
    putLegacy('private/avatar/9/ada.png', pngBytes());
    symlink($outside, legacyStorage().'/private/avatar/9/link.png');

    $result = files($this->report)->import('profil', avatarRow($path), 'avatar_file_path', new AvatarRule);
    unlink($outside);

    expect($result)->toBeNull()
        ->and($this->report->findingsOf(FindingCode::RejectedFile)[0]->detail)->toBe('avatar_file_path: path tidak sah')
        ->and(DB::table('legacy_files')->first())->status->toBe('rejected')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'traversal' => 'private/avatar/../../.env',
    'absolute' => '/etc/passwd',
    'outside private' => 'avatar/9/a.png',
    'dot segment' => 'private/./avatar/9/ada.png',
    'nul byte' => "private/avatar/9/a\0.png",
    'symlink out of root' => 'private/avatar/9/link.png',
]);

it('rejects dangerous or non-image avatars', function (string $name, string $bytes, string $reason) {
    putLegacy("private/avatar/9/{$name}", $bytes);

    expect(files($this->report)->import('profil', avatarRow("private/avatar/9/{$name}"), 'avatar_file_path', new AvatarRule))->toBeNull()
        ->and($this->report->findingsOf(FindingCode::RejectedFile)[0]->detail)->toBe("avatar_file_path: {$reason}");
    Storage::disk('local')->assertMissing("legacy/avatar/9/{$name}");
})->with([
    ['x.php6', '<?php', 'ekstensi tidak diizinkan'],
    ['x.shtml', '<!--#exec-->', 'ekstensi tidak diizinkan'],
    ['tanpa-ekstensi', 'x', 'ekstensi tidak diizinkan'],
    ['x.png', 'bukan gambar', 'isi bukan gambar JPG/PNG'],
    ['besar.jpg', jpgBytes(2048 * 1024 + 1), 'lebih dari 2 MB'],
]);

it('accepts an upper-case extension and a jpeg of exactly 2 MB', function () {
    putLegacy('private/avatar/9/FOTO.JPG', jpgBytes(2048 * 1024));

    expect(files($this->report)->import('profil', avatarRow('private/avatar/9/FOTO.JPG'), 'avatar_file_path', new AvatarRule))
        ->toBe('legacy/avatar/9/FOTO.JPG');
});

it('never puts the path or a value in the report', function () {
    putLegacy('private/avatar/9/x.php6', '<?php');
    $files = files($this->report);
    $files->import('profil', avatarRow('private/avatar/9/x.php6'), 'avatar_file_path', new AvatarRule);
    $files->import('profil', LegacyRow::of('user_profiles', (object) ['id' => 10, 'avatar_file_path' => 'private/avatar/10/hilang.png']), 'avatar_file_path', new AvatarRule);

    expect($this->report->toMarkdown())->not->toContain('private/avatar')->not->toContain('x.php6')
        ->and($this->report->toJson())->not->toContain('private/avatar');
});

it('fails when the copy does not match the source checksum', function () {
    putLegacy('private/avatar/9/a.png', pngBytes());
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('writeStream')->andReturn(true);
    $disk->shouldReceive('readStream')->andReturn(fopen('php://memory', 'rb'));

    expect(fn () => (new LegacyFiles(legacyStorage(), $disk, $this->report))
        ->import('profil', avatarRow('private/avatar/9/a.png'), 'avatar_file_path', new AvatarRule))
        ->toThrow(RuntimeException::class, 'salinan legacy_files tidak cocok');
});

it('refuses a storage root that is missing or unreadable', function (?string $path) {
    config(['legacy.storage_path' => $path]);

    expect(fn () => LegacyFiles::fromConfig($this->report))->toThrow(InvalidStorageRoot::class);
})->with([null, '', '/tidak/ada/sama/sekali']);

it('builds from the configured root', function () {
    config(['legacy.storage_path' => legacyStorage()]);
    Storage::fake('local');
    putLegacy('private/a.png', pngBytes());

    expect(LegacyFiles::fromConfig($this->report)->import('profil', avatarRow('private/a.png'), 'avatar_file_path', new AvatarRule))->toBe('legacy/a.png');
});

it('returns the copied path, size, and extension', function () {
    putLegacy('private/books/4/a.PDF', 'abc');
    $file = legacyContext()->files->importFile('luaran', LegacyRow::of('books', (object) ['id' => 4, 'file_path' => 'private/books/4/a.PDF']), 'file_path', new DocumentRule);

    expect($file->path)->toBe('legacy/books/4/a.PDF')->and($file->bytes)->toBe(3)->and($file->extension)->toBe('pdf')
        ->and(DB::table('legacy_files')->value('target_disk'))->toBe('local');
});

it('copies onto another disk under its own prefix', function () {
    $public = Storage::fake('public');
    putLegacy('private/post_files/2/b.pdf', 'xy');
    $file = legacyContext()->files->onDisk('public', 'announcements/legacy/')->importFile('pengumuman', LegacyRow::of('post_files', (object) ['id' => 2, 'file_path' => 'private/post_files/2/b.pdf']), 'file_path', new DocumentRule);

    expect($file->path)->toBe('announcements/legacy/post_files/2/b.pdf')->and($public->exists($file->path))->toBeTrue()
        ->and(DB::table('legacy_files')->where('source_id', 2)->value('target_disk'))->toBe('public');
});

it('keeps import() returning the path only', function () {
    putLegacy('private/books/5/c.pdf', 'abc');
    $files = legacyContext()->files;

    expect($files->import('luaran', LegacyRow::of('books', (object) ['id' => 5, 'file_path' => 'private/books/5/c.pdf']), 'file_path', new DocumentRule))->toBe('legacy/books/5/c.pdf')
        ->and($files->import('luaran', LegacyRow::of('books', (object) ['id' => 6, 'file_path' => null]), 'file_path', new DocumentRule))->toBeNull()
        ->and($files->importFile('luaran', LegacyRow::of('books', (object) ['id' => 6, 'file_path' => '']), 'file_path', new DocumentRule))->toBeNull();
});

function bookRow(?string $path): LegacyRow
{
    return LegacyRow::of('books', (object) ['id' => 7, 'file_path' => $path]);
}

// B33 — buku v1 hidup di disk public v1 (`books/<waktu>_<nama asli>`); salinannya di <storage>/public/books/.
it('[B33] copies a v1 book with spaces and brackets from public/books under a safe name', function () {
    putLegacy('public/books/1716950000_Buku Ajar (Edisi 2).pdf', $pdf = '%PDF-1.4 buku');

    $file = files($this->report)->importFile('luaran', bookRow('books/1716950000_Buku Ajar (Edisi 2).pdf'), 'file_path', new DocumentRule);

    expect($file?->path)->toBe('legacy/books/7-1716950000_Buku_Ajar_Edisi_2_.pdf')
        ->and($file?->extension)->toBe('pdf')
        ->and(DB::table('legacy_files')->first())->status->toBe('copied')->sha256->toBe(hash('sha256', $pdf))
        ->and($this->report->findings())->toBe([]);
    Storage::disk('local')->assertExists('legacy/books/7-1716950000_Buku_Ajar_Edisi_2_.pdf');
});

it('[B33] reports a book missing from public/books', function () {
    putLegacy('private/books/1716950000_ada.pdf', '%PDF-1.4');

    expect(files($this->report)->import('luaran', bookRow('books/1716950000_ada.pdf'), 'file_path', new DocumentRule))->toBeNull()
        ->and(ids($this->report, FindingCode::MissingFile))->toBe([7]);
});

it('[B33] rejects book paths that leave public/books', function (string $path) {
    $outside = tempnam(sys_get_temp_dir(), 'legacy-outside-');
    file_put_contents($outside, '%PDF-1.4');
    putLegacy('public/books/ada.pdf', '%PDF-1.4');
    symlink($outside, legacyStorage().'/public/books/link.pdf');

    $result = files($this->report)->import('luaran', bookRow($path), 'file_path', new DocumentRule);
    unlink($outside);

    expect($result)->toBeNull()
        ->and($this->report->findingsOf(FindingCode::RejectedFile)[0]->detail)->toBe('file_path: path tidak sah')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'traversal' => 'books/../private/avatar/9/a.png',
    'nested' => 'books/sub/ada.pdf',
    'dot dot name' => 'books/..',
    'control character' => "books/a\nb.pdf",
    'nul byte' => "books/a\0.pdf",
    'symlink out of root' => 'books/link.pdf',
]);
