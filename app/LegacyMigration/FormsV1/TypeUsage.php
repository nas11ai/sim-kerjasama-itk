<?php

namespace App\LegacyMigration\FormsV1;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;

/**
 * Apa yang benar-benar dipakai satu jenis pengajuan v1: persen monev dan jenis file tambahan.
 * Hanya membaca; pengarsipan tabel acuannya milik langkah form-v1.
 */
final class TypeUsage
{
    /**
     * @param  list<int>  $percents  unik, terurut naik
     * @param  list<FileTypeField>  $fileTypes  terurut id
     */
    private function __construct(
        public readonly array $percents,
        public readonly array $fileTypes,
    ) {}

    /**
     * $step null: dibaca ulang oleh langkah sesudah form-v1, jadi temuan nama monev tidak dicatat dua kali.
     *
     * @return array<int, TypeUsage> kunci = id submission_types v1, termasuk jenis tanpa pengajuan
     */
    public static function read(MigrationContext $context, ?string $step): array
    {
        $monevPercents = self::monevPercents($context, $step);
        $fields = self::fileFields($context);

        $usages = [];
        foreach ($context->source->table('submission_types')->orderBy('id')->get() as $row) {
            $type = LegacyRow::of('submission_types', $row)->id();
            $usages[$type] = self::build(
                self::typeIds($context, 'submission_monevs', 'monev_id', $type),
                $monevPercents,
                self::typeIds($context, 'submission_additional_files', 'file_type_id', $type),
                $fields,
            );
        }

        return $usages;
    }

    /**
     * @param  list<int>  $monevIds
     * @param  array<int, int|null>  $monevPercents
     * @param  list<int>  $fileTypeIds
     * @param  array<int, FileTypeField>  $fields
     */
    private static function build(array $monevIds, array $monevPercents, array $fileTypeIds, array $fields): self
    {
        $percents = [];
        $used = [];
        foreach ($monevIds as $id) {
            $percents[] = $monevPercents[$id] ?? null;
        }
        foreach ($fileTypeIds as $id) {
            if (!isset($fields[$id])) {
                continue;
            }
            $used[] = $fields[$id];
            $percents[] = $fields[$id]->percent;
        }
        $percents = array_values(array_unique(array_filter($percents, static fn (?int $p): bool => $p !== null)));
        sort($percents);

        return new self($percents, $used);
    }

    /**
     * @return list<int> id acuan yang dipakai pengajuan jenis ini, terurut
     */
    private static function typeIds(MigrationContext $context, string $table, string $column, int $type): array
    {
        $ids = [];
        $rows = $context->source->table($table)
            ->join('submissions', 'submissions.id', '=', "{$table}.submission_id")
            ->where('submissions.submission_type_id', $type)
            ->distinct()
            ->orderBy("{$table}.{$column}")
            ->get(["{$table}.{$column} as ref"]);
        foreach ($rows as $row) {
            $ids[] = LegacyRow::of($table, $row)->int('ref');
        }

        return $ids;
    }

    /**
     * @return array<int, int|null> id monev => persen
     */
    private static function monevPercents(MigrationContext $context, ?string $step): array
    {
        $out = [];
        foreach ($context->source->table('monevs')->orderBy('id')->get() as $row) {
            $monev = LegacyRow::of('monevs', $row);
            $out[$monev->id()] = MonevPercent::of($monev->string('nama'));
            if ($out[$monev->id()] === null && $step !== null) {
                $context->report->add(new Finding($step, FindingCode::InvalidValue, 'monevs', $monev->id(), 'nama monev tanpa 70/100'));
            }
        }

        return $out;
    }

    /**
     * @return array<int, FileTypeField> id file type => field
     */
    private static function fileFields(MigrationContext $context): array
    {
        $isUrl = [];
        foreach ($context->source->table('file_type_formats')->get() as $row) {
            $format = LegacyRow::of('file_type_formats', $row);
            $isUrl[$format->id()] = strtolower(trim($format->string('nama'))) === 'url';
        }

        $types = [];
        foreach ($context->source->table('file_types')->orderBy('id')->get() as $row) {
            $types[] = LegacyRow::of('file_types', $row);
        }
        $labels = FileTypeLabels::of($types);

        $out = [];
        foreach ($types as $type) {
            $format = $type->nullableInt('file_type_format_id');
            // Persen dari nama v1, bukan dari label: akhiran "(v1 #70)" bukan persen.
            $percent = MonevPercent::of(trim($type->string('nama')));
            $out[$type->id()] = new FileTypeField($type->id(), $labels[$type->id()], $format !== null && ($isUrl[$format] ?? false), $percent);
        }

        return $out;
    }
}
