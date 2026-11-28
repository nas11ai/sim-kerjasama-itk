<?php

namespace App\LegacyMigration\FormsV1;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use Carbon\CarbonImmutable;

/**
 * BR-FE-11/12 — jangkar waktu Form v1 = pengajuan v1 tertua (kolom tersimpan UTC), supaya pengajuan itu melihat semua
 * field dan Judul tetap wajib baginya. Tanpa pengajuan: waktu mulai langkah.
 */
final class FormV1Anchor
{
    public static function read(MigrationContext $context): CarbonImmutable
    {
        $oldest = $context->source->table('submissions')->whereNotNull('created_at')->where('created_at', '>', '1900-01-01')->min('created_at');
        $parsed = is_string($oldest) ? LegacyRow::of('submissions', (object) ['id' => 0, 'created_at' => $oldest])->utcDateTime('created_at') : null;

        return $parsed ?? CarbonImmutable::now();
    }
}
