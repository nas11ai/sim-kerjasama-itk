<?php

namespace App\LegacyMigration\FormsV1;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use Carbon\CarbonImmutable;

/**
 * BR-FE-11/12 — jangkar waktu Form v1 = pengajuan v1 tertua (kolom tersimpan UTC), supaya pengajuan itu melihat semua
 * field dan Judul tetap wajib baginya. Tanpa pengajuan: waktu mulai langkah. Berkas aturan berlaku seperti di langkah
 * pengajuan (B31 d); temuan lewatinya dicatat di sana.
 */
final class FormV1Anchor
{
    public static function read(MigrationContext $context): CarbonImmutable
    {
        $oldest = null;
        foreach ($context->source->table('submissions')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('submissions', $raw);
            if ($context->rules->skipReason('submissions', $original->id()) !== null) {
                continue;
            }
            $created = $context->rules->apply($original)->utcDateTime('created_at');
            if ($created !== null && $created->year >= 1900 && ($oldest === null || $created->lt($oldest))) {
                $oldest = $created;
            }
        }

        return $oldest ?? CarbonImmutable::now();
    }
}
