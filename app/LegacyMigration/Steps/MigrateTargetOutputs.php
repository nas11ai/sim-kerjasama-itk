<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Target luaran v1 menjadi submission_target_outputs (BR-SM-14). Nama jenis v1 dipetakan ke kode output_type_definitions;
 * description menyimpan nama v1 supaya Publikasi Ilmiah dan Artikel LPPM (keduanya article) tetap terbedakan.
 */
final class MigrateTargetOutputs implements Step
{
    public const NAME = 'target-luaran';

    private const BATCH = 500;

    private const CODES = [
        'Publikasi Ilmiah' => 'article', 'Artikel LPPM' => 'article', 'Pertemuan Ilmiah' => 'meeting',
        'HAKI' => 'ip', 'Prototype' => 'prototype', 'Buku' => 'book', 'PKS' => 'pks',
    ];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        $types = $this->typeNames($context);
        [$total, $written] = [0, 0];
        foreach ($context->source->table('submission_outers')->orderBy('id')->get()->chunk(self::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of('submission_outers', $raw), $chunk->all());
            $rows = array_values(array_filter(array_map(fn (LegacyRow $original): ?array => $this->row($context, $submissions, $types, $original), $originals)));
            $rows === [] || DB::table('submission_target_outputs')->insert($rows);
            $context->archive->archive('submission_outers', $originals);
            $total += count($originals);
            $written += count($rows);
        }
        $context->report->count(new RowCount(self::NAME, 'submission_outers', $total, 'submission_target_outputs', $written));
    }

    /**
     * @param  array<int, string>  $types
     * @return array{form_submission_id: int, output_type: string, description: string, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}|null
     */
    private function row(MigrationContext $context, MigratedSubmissions $submissions, array $types, LegacyRow $original): ?array
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $row = $context->rules->apply($original);
        $submission = $submissions->find($row->int('submission_id'));
        if ($submission === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submission_outers', $row->id(), 'pengajuan tidak dimigrasikan, baris dilewati'));

            return null;
        }
        $name = $types[$row->int('submission_outer_type_id')] ?? null;
        if ($name === null || !isset(self::CODES[$name])) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submission_outers', $row->id(), 'jenis luaran v1 tidak dikenal, baris dilewati'));

            return null;
        }

        return [
            'form_submission_id' => $submission, 'output_type' => self::CODES[$name], 'description' => $name,
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    /**
     * Jenis luaran v1 dibaca dan diarsip sekali di sini.
     *
     * @return array<int, string>
     */
    private function typeNames(MigrationContext $context): array
    {
        $names = [];
        $originals = [];
        foreach ($context->source->table('submission_outer_types')->orderBy('id')->get() as $raw) {
            $row = LegacyRow::of('submission_outer_types', $raw);
            $originals[] = $row;
            $names[$row->id()] = trim($row->nullableString('nama') ?? '');
        }
        $context->archive->archive('submission_outer_types', $originals);

        return $names;
    }
}
