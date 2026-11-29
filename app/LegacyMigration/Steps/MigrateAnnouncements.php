<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Announcements\PostFiles;
use App\LegacyMigration\Announcements\PostVisibility;
use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\Support\Announcement\AnnouncementHtml;
use Illuminate\Support\Facades\DB;

/**
 * Post v1 menjadi pengumuman publik beserta lampirannya. Post yang v1 tidak tampilkan tetap dimigrasikan dengan
 * expired_at terisi, sehingga tersembunyi dari pembaca tetapi masih ada di layar kelola.
 */
final class MigrateAnnouncements implements Step
{
    public const NAME = 'pengumuman';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $statuses = $this->names($context, 'post_statuses');
        $fileStatuses = $this->names($context, 'post_file_statuses');
        $allFiles = ArchivedRows::read($context, 'post_files');
        $active = $this->activeByPost($context, $allFiles, $fileStatuses);
        $text = new ColumnText($context, self::NAME);
        $posts = ArchivedRows::read($context, 'posts');
        [$migrated, $migratedFiles] = [0, 0];
        foreach ($posts as $post) {
            $postFiles = $active[$post->id()] ?? [];
            $id = $this->announcement($context, $text, $post, PostVisibility::hiddenInV1($post, $postFiles, $statuses));
            if ($id === null) {
                continue;
            }
            $migrated++;
            $migratedFiles += $this->attach($context, $id, $postFiles);
            unset($active[$post->id()]);
        }
        $this->reportUnattached($context, $active);
        $context->report->count(new RowCount(self::NAME, 'posts', count($posts), 'announcements', $migrated));
        $context->report->count(new RowCount(self::NAME, 'post_files', count($allFiles), 'announcement_files', $migratedFiles));
    }

    private function announcement(MigrationContext $context, ColumnText $text, LegacyRow $original, bool $hidden): ?int
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $post = $context->rules->apply($original);
        $author = $context->ids->find('users', $post->int('user_id'), 'users');
        if ($author === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'posts', $post->id(), 'penulis tidak dimigrasikan, baris dilewati'));

            return null;
        }
        if ($hidden) {
            $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, 'posts', $post->id(), 'expired_at diisi dari updated_at: post tidak tampil di v1'));
        }
        $id = DB::table('announcements')->insertGetId([
            'title' => $this->title($context, $text, $post),
            'content' => AnnouncementHtml::sanitize($post->nullableString('isi') ?? ''),
            'type' => 'public',
            'expired_at' => $hidden ? ($post->utcDateTime('updated_at') ?? $post->utcDateTime('created_at')) : null,
            'created_by' => $author,
            'created_at' => $post->utcDateTime('created_at'),
            'updated_at' => $post->utcDateTime('updated_at'),
        ]);
        $context->ids->record('posts', $post->id(), 'announcements', $id);

        return $id;
    }

    /**
     * Keputusan builder MIG-5 butir 4: judul kosong tidak ditebak; post tetap dipindah dan dilaporkan.
     */
    private function title(MigrationContext $context, ColumnText $text, LegacyRow $post): string
    {
        $title = trim($post->nullableString('judul') ?? '');
        if ($title === '') {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'posts', $post->id(), 'judul: kosong di v1'));
        }

        return $text->fit($post, 'announcements.title', $title);
    }

    /**
     * @param  list<LegacyRow>  $active
     */
    private function attach(MigrationContext $context, int $announcementId, array $active): int
    {
        $n = 0;
        $files = new PostFiles($context, self::NAME);
        foreach ($active as $file) {
            if ($files->attach($file, $announcementId, $n + 1)) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Lampiran yang dilewati berkas aturan dilaporkan dan dilompati; `fix` diterapkan sebelum status dan post dibaca (B36).
     * Lampiran yang bukan Aktif dilaporkan dan dibuang.
     *
     * @param  list<LegacyRow>  $files
     * @param  array<int, string>  $statuses
     * @return array<int, list<LegacyRow>> id post => lampiran Aktif
     */
    private function activeByPost(MigrationContext $context, array $files, array $statuses): array
    {
        $grouped = [];
        foreach ($files as $original) {
            if (RuleSkip::applies($context, self::NAME, $original)) {
                continue;
            }
            $file = $context->rules->apply($original);
            $status = $file->nullableInt('post_file_status_id');
            if ($status === null || ($statuses[$status] ?? '') !== PostVisibility::ACTIVE) {
                $context->report->add(new Finding(self::NAME, FindingCode::InactiveRow, 'post_files', $file->id(), 'Baris nonaktif di v1, tidak dipindah'));

                continue;
            }
            $postId = $file->nullableInt('post_id');
            if ($postId === null) {
                $this->orphan($context, $file, 'post_id kosong, lampiran tidak dipindah');

                continue;
            }
            $grouped[$postId][] = $file;
        }

        return $grouped;
    }

    /**
     * Lampiran Aktif yang tersisa: post-nya dilewati (penulis tidak dimigrasikan atau aturan lewati) atau tidak ada.
     *
     * @param  array<int, list<LegacyRow>>  $remaining
     */
    private function reportUnattached(MigrationContext $context, array $remaining): void
    {
        foreach ($remaining as $files) {
            foreach ($files as $file) {
                $this->orphan($context, $file, 'post dilewati atau tidak ada, lampiran tidak dipindah');
            }
        }
    }

    private function orphan(MigrationContext $context, LegacyRow $file, string $reason): void
    {
        $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'post_files', $file->id(), $reason));
    }

    /**
     * @return array<int, string> id => nama yang sudah di-trim
     */
    private function names(MigrationContext $context, string $table): array
    {
        $names = [];
        foreach (ArchivedRows::read($context, $table) as $row) {
            $names[$row->id()] = trim($row->nullableString('nama') ?? '');
        }

        return $names;
    }
}
