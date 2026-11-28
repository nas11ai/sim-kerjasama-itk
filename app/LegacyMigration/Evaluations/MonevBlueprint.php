<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\FormsV1\FormV1Anchor;
use App\LegacyMigration\FormsV1\MonevPercent;
use App\LegacyMigration\FormsV1\TypeUsage;
use App\LegacyMigration\FormsV1\V1Blueprint;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateMonevEvaluations;
use Carbon\CarbonImmutable;

/**
 * Kuesioner v1 dikelompokkan per (jenis, monev): satu Form Evaluasi per kelompok, satu versi per kuesioner urut
 * (version, id), dipasang di siklus Form v1 yang persennya sama dengan nama monev (keputusan builder 4).
 */
final class MonevBlueprint
{
    /**
     * @param  array<int, TypeUsage>  $usages
     */
    private function __construct(
        private readonly MigrationContext $context,
        private readonly ColumnText $text,
        private readonly MonevRows $rows,
        private readonly array $usages,
        private readonly CarbonImmutable $anchor,
    ) {}

    /**
     * @return list<MonevEvaluation> urut jenis lalu monev
     */
    public static function read(MigrationContext $context, ColumnText $text): array
    {
        $rows = MonevRows::load($context);
        $blueprint = new self($context, $text, $rows, TypeUsage::read($context, null), FormV1Anchor::read($context));
        $groups = [];
        foreach ($rows->questionnaires as $questionnaire) {
            $groups[$questionnaire->nullableInt('submission_type_id') ?? 0][$questionnaire->nullableInt('monev_id') ?? 0][] = $questionnaire;
        }
        ksort($groups);

        $out = [];
        foreach ($groups as $type => $byMonev) {
            ksort($byMonev);
            foreach ($byMonev as $monev => $questionnaires) {
                $evaluation = $blueprint->evaluation($type, $monev, $questionnaires);
                if ($evaluation !== null) {
                    $out[] = $evaluation;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<LegacyRow>  $questionnaires
     */
    private function evaluation(int $type, int $monevId, array $questionnaires): ?MonevEvaluation
    {
        $monev = $this->rows->monevs[$monevId] ?? null;
        $typeName = $this->rows->types[$type] ?? null;
        if ($monev === null || $typeName === null || !isset($this->usages[$type])) {
            return $this->skip($questionnaires, FindingCode::OrphanReference, 'monev atau jenis tidak dimigrasikan, dilewati');
        }
        $monevName = trim($monev->string('nama'));
        $cycle = $this->cycleOf($this->usages[$type], $monevName);
        if ($cycle === null) {
            return $this->skip($questionnaires, FindingCode::InvalidValue, 'monev tanpa siklus di jenis ini, dilewati');
        }
        $title = $this->text->fit($questionnaires[0], 'review_evaluation_forms.title', "Evaluasi {$monevName} {$typeName} (v1)");

        return new MonevEvaluation($type, $monevId, $title, $cycle, $monev->nullableInt('is_active') === 1, $this->versions($questionnaires));
    }

    private function cycleOf(TypeUsage $usage, string $monevName): ?int
    {
        $percent = MonevPercent::of($monevName);

        return $percent === null ? null : V1Blueprint::from($usage)->cycleOf($percent);
    }

    /**
     * @param  list<LegacyRow>  $questionnaires
     * @return list<MonevVersion> urut (version, id), bernomor 1..n
     */
    private function versions(array $questionnaires): array
    {
        usort($questionnaires, static fn (LegacyRow $a, LegacyRow $b): int => [$a->nullableInt('version') ?? 0, $a->id()] <=> [$b->nullableInt('version') ?? 0, $b->id()]);
        $questions = new MonevQuestions($this->context, $this->text, $this->rows);
        $versions = [];
        foreach ($questionnaires as $index => $questionnaire) {
            $at = $questionnaire->utcDateTime('created_at') ?? $this->anchor;
            $versions[] = new MonevVersion($questionnaire->id(), $index + 1, $at, $questions->of($questionnaire->id()));
        }

        return $versions;
    }

    /**
     * @param  list<LegacyRow>  $questionnaires
     */
    private function skip(array $questionnaires, FindingCode $code, string $detail): null
    {
        foreach ($questionnaires as $questionnaire) {
            $this->context->report->add(new Finding(MigrateMonevEvaluations::NAME, $code, 'questionnaire_forms', $questionnaire->id(), $detail));
        }

        return null;
    }
}
