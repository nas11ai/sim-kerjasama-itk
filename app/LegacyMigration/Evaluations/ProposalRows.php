<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Steps\MigrateProposalEvaluations;

/**
 * Rubrik penilaian proposal v1 (komponen, indikator, skala, statusnya) sesudah berkas aturan. Setiap tabel rubrik
 * dibaca dan diarsip sekali di sini; nama skema dibaca saja karena sudah diarsip langkah skema.
 */
final class ProposalRows
{
    private const STEP = MigrateProposalEvaluations::NAME;

    /**
     * @param  list<LegacyRow>  $components  urut id
     * @param  array<int, list<LegacyRow>>  $indicators  id komponen => indikator urut id
     * @param  array<int, list<LegacyRow>>  $scales  id indikator => skala urut id
     * @param  array<string, array<int, bool>>  $active  tabel status => id status => Aktif
     * @param  array<int, string>  $schemes  id skema v1 => nama
     */
    private function __construct(
        public readonly array $components,
        public readonly array $indicators,
        public readonly array $scales,
        private readonly array $active,
        private readonly array $schemes,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $active = [];
        foreach (['evaluation_component_statuses', 'evaluation_indicator_statuses', 'scale_definition_statuses'] as $table) {
            foreach (ArchivedRows::read($context, $table) as $row) {
                $active[$table][$row->id()] = trim($row->string('nama')) === 'Aktif';
            }
        }

        return new self(
            self::rows($context, 'evaluation_components'),
            self::grouped(self::rows($context, 'evaluation_indicators'), 'evaluation_component_id'),
            self::grouped(self::rows($context, 'scale_definitions'), 'evaluation_indicator_id'),
            $active,
            self::schemes($context),
        );
    }

    public function active(string $statusTable, ?int $statusId): bool
    {
        return $statusId !== null && ($this->active[$statusTable][$statusId] ?? false);
    }

    public function schemeName(int $schemeId): string
    {
        return $this->schemes[$schemeId] ?? "skema v1 #{$schemeId}";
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

    /**
     * @return array<int, string>
     */
    private static function schemes(MigrationContext $context): array
    {
        $names = [];
        foreach ($context->source->table('schemes')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('schemes', $raw);
            if ($context->rules->skipReason('schemes', $original->id()) === null) {
                $names[$original->id()] = trim($context->rules->apply($original)->string('nama'));
            }
        }

        return $names;
    }
}
