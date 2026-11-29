<?php

namespace App\LegacyMigration\Schemes;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Batas anggota v1 per skema: `jumlah_anggota` kategori pengajuan terbaru yang memuat skema itu. Kategori dengan id
 * terbesar dianggap terbaru (id v1 bertambah menurut waktu); kategori tanpa jumlah tidak dihitung.
 */
final class CategoryMemberLimits
{
    /**
     * @return array<int, int> id skema v1 => jumlah_anggota
     */
    public static function bySchemeId(MigrationContext $context): array
    {
        $caps = self::caps($context);
        $latest = [];
        foreach (self::rows($context, 'scheme_submission_categories') as $link) {
            $scheme = $link->nullableInt('scheme_id');
            $category = $link->nullableInt('submission_category_id');
            if ($scheme !== null && $category !== null && isset($caps[$category])) {
                $latest[$scheme] = max($latest[$scheme] ?? 0, $category);
            }
        }

        return array_map(static fn (int $category): int => $caps[$category], $latest);
    }

    /**
     * @return array<int, int> id kategori v1 => jumlah_anggota (> 0)
     */
    private static function caps(MigrationContext $context): array
    {
        $caps = [];
        foreach (self::rows($context, 'submission_categories') as $category) {
            $members = $category->nullableInt('jumlah_anggota');
            if ($members !== null && $members > 0) {
                $caps[$category->id()] = $members;
            }
        }

        return $caps;
    }

    /**
     * Baris sesudah berkas aturan; yang dilewati dilaporkan langkah periode (pengarsip kedua tabel), di sini diam.
     *
     * @return list<LegacyRow>
     */
    private static function rows(MigrationContext $context, string $table): array
    {
        $rows = [];
        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of($table, $raw);
            if ($context->rules->skipReason($table, $original->id()) === null) {
                $rows[] = $context->rules->apply($original);
            }
        }

        return $rows;
    }
}
