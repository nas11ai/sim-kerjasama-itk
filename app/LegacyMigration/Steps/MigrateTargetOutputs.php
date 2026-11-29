<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use Carbon\CarbonImmutable;

/**
 * Target luaran v1 menjadi submission_target_outputs (BR-SM-14). Nama jenis v1 dipetakan ke kode output_type_definitions;
 * description menyimpan nama v1 supaya Publikasi Ilmiah dan Artikel LPPM (keduanya article) tetap terbedakan.
 */
final class MigrateTargetOutputs implements Step
{
    public const NAME = 'target-luaran';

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
        (new ChunkedCopy($context, self::NAME))->run('submission_outers', 'submission_target_outputs', fn (LegacyRow $original): ?array => $this->row($context, $submissions, $types, $original));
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
     * @return array<int, string>
     */
    private function typeNames(MigrationContext $context): array
    {
        $names = [];
        foreach (ArchivedRows::read($context, 'submission_outer_types') as $type) {
            $names[$type->id()] = trim($type->nullableString('nama') ?? '');
        }

        return $names;
    }
}
