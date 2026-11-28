<?php

namespace App\LegacyMigration\Periods;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Jenis pengajuan v1 yang tahapnya ditautkan ke satu periode: jenis skema kategori periode
 * ditambah jenis pengajuan yang sudah masuk periode itu (jenis pengajuan bisa beda dari jenis skemanya).
 */
final class LinkedTypes
{
    /**
     * @return array<int, list<int>> id periode v1 => id jenis v1, unik dan terurut
     */
    public static function read(MigrationContext $context): array
    {
        $categoryTypes = self::categoryTypes($context);

        $linked = [];
        foreach ($context->source->table('submission_periods')->orderBy('id')->get() as $raw) {
            $period = LegacyRow::of('submission_periods', $raw);
            $category = $period->nullableInt('submission_category_id');
            $linked[$period->id()] = $category === null ? [] : $categoryTypes[$category] ?? [];
        }

        foreach ($context->source->table('submissions')->whereNotNull('submission_period_id')->whereNotNull('submission_type_id')
            ->distinct()->get(['submission_period_id', 'submission_type_id']) as $raw) {
            $submission = LegacyRow::of('submissions', $raw);
            $linked[$submission->int('submission_period_id')][] = $submission->int('submission_type_id');
        }

        return array_map(static function (array $types): array {
            $unique = array_values(array_unique($types));
            sort($unique);

            return $unique;
        }, $linked);
    }

    /**
     * @return array<int, list<int>> id kategori v1 => id jenis pengajuan skema-skemanya
     */
    private static function categoryTypes(MigrationContext $context): array
    {
        $schemeTypes = [];
        foreach ($context->source->table('schemes')->orderBy('id')->get() as $raw) {
            $scheme = LegacyRow::of('schemes', $raw);
            $schemeTypes[$scheme->id()] = $scheme->nullableInt('submission_type_id');
        }

        $categoryTypes = [];
        foreach ($context->source->table('scheme_submission_categories')->orderBy('id')->get() as $raw) {
            $link = LegacyRow::of('scheme_submission_categories', $raw);
            $type = $schemeTypes[$link->int('scheme_id')] ?? null;
            if ($type !== null) {
                $categoryTypes[$link->int('submission_category_id')][] = $type;
            }
        }

        return $categoryTypes;
    }
}
