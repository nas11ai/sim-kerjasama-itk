<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\Files\DocumentRule;
use App\LegacyMigration\FormsV1\FormV1;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateMonevReports;
use Carbon\CarbonImmutable;

/**
 * Isian laporan monev satu siklus dari file tambahan v1 (keputusan builder 11): field file berisi jalur hasil salinan,
 * field URL berisi tautan http(s). File ganda per field: yang terbaru menang dan yang lain tidak disalin.
 */
final class ReportAnswers
{
    private const STEP = MigrateMonevReports::NAME;

    /**
     * @return array<int, array{value: string, file: int, at: CarbonImmutable}> id field =>
     */
    public static function of(ReportCycle $cycle, FormV1 $form, MigrationContext $context): array
    {
        $monev = $form->monev[$cycle->cycle];
        $types = array_column($monev['labels'], 'type', 'form_field_id');
        $out = [];
        foreach (self::byField($cycle, $monev['fields'], $context) as $field => $rows) {
            $winner = array_pop($rows);
            foreach ($rows as $loser) {
                self::report($context, FindingCode::DuplicateRow, $loser, "file lebih baru #{$winner->id()} dipakai untuk field yang sama");
            }
            $answer = self::answer($context, $winner, ($types[$field] ?? 'file') === 'url');
            if ($answer !== null) {
                $out[$field] = $answer;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $fields  id jenis file v1 => id field
     * @return array<int, non-empty-list<LegacyRow>> id field => file urut (created_at, id), terbaru di akhir
     */
    private static function byField(ReportCycle $cycle, array $fields, MigrationContext $context): array
    {
        $files = $cycle->files;
        usort($files, self::older(...));
        $byField = [];
        foreach ($files as $file) {
            $field = $fields[$file->nullableInt('file_type_id') ?? 0] ?? null;
            if ($field === null) {
                self::report($context, FindingCode::InvalidValue, $file, 'jenis file tanpa field di siklusnya, dilewati');

                continue;
            }
            $byField[$field][] = $file;
        }

        return $byField;
    }

    private static function older(LegacyRow $a, LegacyRow $b): int
    {
        return [$a->nullableString('created_at') ?? '', $a->id()] <=> [$b->nullableString('created_at') ?? '', $b->id()];
    }

    /**
     * @return array{value: string, file: int, at: CarbonImmutable}|null
     */
    private static function answer(MigrationContext $context, LegacyRow $file, bool $isUrl): ?array
    {
        $value = $isUrl ? self::url($context, $file) : self::path($context, $file);
        $at = $file->utcDateTime('created_at') ?? $file->utcDateTime('updated_at') ?? CarbonImmutable::now();

        return $value === null ? null : ['value' => $value, 'file' => $file->id(), 'at' => $at];
    }

    private static function url(MigrationContext $context, LegacyRow $file): ?string
    {
        $url = trim($file->nullableString('file_url') ?? '');
        if (preg_match('#\Ahttps?://#i', $url) === 1) {
            return $url;
        }

        return self::invalid($context, $file, $url === '' ? 'file_url kosong' : 'file_url bukan tautan http(s)');
    }

    private static function path(MigrationContext $context, LegacyRow $file): ?string
    {
        if (($file->nullableString('file_path') ?? '') === '') {
            return self::invalid($context, $file, 'file_path dan file_url kosong');
        }

        return $context->files->import(self::STEP, $file, 'file_path', new DocumentRule);
    }

    private static function invalid(MigrationContext $context, LegacyRow $file, string $detail): null
    {
        self::report($context, FindingCode::InvalidValue, $file, $detail);

        return null;
    }

    private static function report(MigrationContext $context, FindingCode $code, LegacyRow $file, string $detail): void
    {
        $context->report->add(new Finding(self::STEP, $code, 'submission_additional_files', $file->id(), $detail));
    }
}
