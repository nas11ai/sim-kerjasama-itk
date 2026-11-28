<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Steps\MigrateMonevEvaluations;

/**
 * Kuesioner monev v1 (kuesioner, pertanyaan, jenis pertanyaan, pilihan) sesudah berkas aturan, dibaca dan diarsip
 * sekali di sini. `monevs` dan `submission_types` sudah diarsip langkah sebelumnya: dibaca saja.
 */
final class MonevRows
{
    private const STEP = MigrateMonevEvaluations::NAME;

    /**
     * @param  list<LegacyRow>  $questionnaires  urut id
     * @param  array<int, list<LegacyRow>>  $questions  id kuesioner => pertanyaan urut id
     * @param  array<int, list<LegacyRow>>  $choices  id pertanyaan => pilihan urut id
     * @param  array<int, string>  $questionTypes  id => nama di-trim
     * @param  array<int, LegacyRow>  $monevs
     * @param  array<int, string>  $types  id jenis => nama di-trim
     */
    private function __construct(
        public readonly array $questionnaires,
        public readonly array $questions,
        public readonly array $choices,
        public readonly array $questionTypes,
        public readonly array $monevs,
        public readonly array $types,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $questionTypes = [];
        foreach (ArchivedRows::read($context, 'question_types') as $row) {
            $questionTypes[$row->id()] = trim($row->string('nama'));
        }
        $monevs = [];
        foreach (self::readOnly($context, 'monevs') as $row) {
            $monevs[$row->id()] = $row;
        }
        $types = [];
        foreach (self::readOnly($context, 'submission_types') as $row) {
            $types[$row->id()] = trim($row->string('nama'));
        }

        return new self(
            self::rows($context, 'questionnaire_forms'),
            self::grouped(self::rows($context, 'questions'), 'questionnaire_form_id'),
            self::grouped(self::rows($context, 'choices'), 'question_id'),
            $questionTypes,
            $monevs,
            $types,
        );
    }

    /**
     * @return list<LegacyRow>
     */
    private static function rows(MigrationContext $context, string $table): array
    {
        $out = [];
        foreach (ArchivedRows::read($context, $table) as $original) {
            if (!RuleSkip::applies($context, self::STEP, $original)) {
                $out[] = $context->rules->apply($original);
            }
        }

        return $out;
    }

    /**
     * Tabel yang sudah diarsip dan dilaporkan langkah lain: berkas aturan diterapkan tanpa temuan ulang.
     *
     * @return list<LegacyRow>
     */
    private static function readOnly(MigrationContext $context, string $table): array
    {
        $out = [];
        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of($table, $raw);
            if ($context->rules->skipReason($table, $original->id()) === null) {
                $out[] = $context->rules->apply($original);
            }
        }

        return $out;
    }

    /**
     * @param  list<LegacyRow>  $rows
     * @return array<int, list<LegacyRow>>
     */
    private static function grouped(array $rows, string $parent): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[$row->int($parent)][] = $row;
        }

        return $out;
    }
}
