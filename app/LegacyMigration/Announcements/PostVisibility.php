<?php

namespace App\LegacyMigration\Announcements;

use App\LegacyMigration\LegacyRow;

/**
 * Apakah v1 menyembunyikan sebuah post dari pembaca: statusnya bukan "Aktif" atau ia tidak punya file Aktif.
 */
final class PostVisibility
{
    public const ACTIVE = 'Aktif';

    /**
     * @param  list<LegacyRow>  $activeFiles  post_files berstatus Aktif milik post ini
     * @param  array<int, string>  $statusNames  id post_statuses => nama
     */
    public static function hiddenInV1(LegacyRow $post, array $activeFiles, array $statusNames): bool
    {
        $status = $post->nullableInt('post_status_id');
        $name = $status === null ? null : ($statusNames[$status] ?? null);

        return $name === null || trim($name) !== self::ACTIVE || $activeFiles === [];
    }
}
