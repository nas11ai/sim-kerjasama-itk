<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\Evaluations\MonevForms;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateMonevScores;
use Carbon\CarbonImmutable;

/**
 * Jawaban v1 satu baris monev sebagai lembar per versi Form monev (satu versi per kuesioner), bentuknya sama dengan
 * ProposalScores::of(). Jawaban di kuesioner (jenis, monev) lain dilewati. Hasil Monev v1 (Lolos/Tidak Lolos) mengisi
 * field Hasil versi terkini; tanpa jawaban, hasil itu menjadi lembar sendiri di versi terbaru (keputusan builder 5).
 */
final class MonevAnswers
{
    public function __construct(
        private readonly MigrationContext $context,
        private readonly MonevForms $forms,
        private readonly MonevLookups $lookups,
        private readonly MonevValues $values,
    ) {}

    /**
     * @param  list<LegacyRow>  $answers  jawaban baris monev ini, urut id
     * @return array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}> id versi =>
     */
    public function group(array $answers, LegacyRow $monevRow, ?string $result): array
    {
        $type = $this->lookups->types[$monevRow->int('submission_id')] ?? 0;
        $groups = [];
        foreach ($this->byQuestion($answers, MonevLookups::group($type, $monevRow->nullableInt('monev_id') ?? 0)) as $question => $rows) {
            $groups = $this->withQuestion($groups, $question, $rows, $monevRow);
        }

        return $result === null ? $groups : $this->withResult($groups, $type, $monevRow, $result);
    }

    /**
     * @param  list<LegacyRow>  $answers
     * @return array<int, non-empty-list<LegacyRow>> id pertanyaan =>
     */
    private function byQuestion(array $answers, string $expected): array
    {
        $byQuestion = [];
        foreach ($answers as $answer) {
            if ($this->belongs($answer, $expected)) {
                $byQuestion[$answer->int('question_id')][] = $answer;
            }
        }

        return $byQuestion;
    }

    /**
     * @param  array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}>  $groups
     * @param  non-empty-list<LegacyRow>  $rows
     * @return array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}>
     */
    private function withQuestion(array $groups, int $question, array $rows, LegacyRow $monevRow): array
    {
        $version = $this->forms->version($this->lookups->questionnaireOf[$question] ?? 0);
        $field = $this->context->ids->find('questions', $question, 'review_form_fields');
        if ($version === null || $field === null) {
            foreach ($rows as $row) {
                $this->report(FindingCode::OrphanReference, $row, 'pertanyaan tidak dimigrasikan, jawaban dilewati');
            }

            return $groups;
        }
        $groups[$version['version']] = self::widen($groups[$version['version']] ?? null, $version, $rows, $monevRow);
        $groups[$version['version']]['values'][$field] = $this->values->of($this->lookups->fieldTypes[$field] ?? 'textarea', $question, $rows);

        return $groups;
    }

    private function belongs(LegacyRow $answer, string $expected): bool
    {
        $questionnaire = $this->lookups->questionnaireOf[$answer->int('question_id')] ?? null;
        if ($questionnaire !== null && ($this->lookups->groupOf[$questionnaire] ?? null) !== $expected) {
            $this->report(FindingCode::InvalidValue, $answer, 'jawaban di kuesioner jenis atau monev lain, dilewati');

            return false;
        }

        return true;
    }

    /**
     * @param  array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}>  $groups
     * @return array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}>
     */
    private function withResult(array $groups, int $type, LegacyRow $monevRow, string $result): array
    {
        $latest = $groups === [] ? $this->forms->latest($type, $monevRow->nullableInt('monev_id') ?? 0) : $this->latestOf($groups);
        if ($latest === null) {
            return $groups;
        }
        $at = $monevRow->utcDateTime('updated_at') ?? $monevRow->utcDateTime('created_at') ?? CarbonImmutable::now();
        $groups[$latest['version']] ??= ['number' => $latest['number'], 'first' => $at, 'last' => $at, 'values' => []];
        $groups[$latest['version']]['values'][$latest['hasil']] = $result;

        return $groups;
    }

    /**
     * @param  non-empty-array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}>  $groups
     * @return array{version: int, number: int, hasil: int}|null
     */
    private function latestOf(array $groups): ?array
    {
        uasort($groups, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        return $this->forms->ofVersion(array_key_last($groups));
    }

    /**
     * @param  array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}|null  $group
     * @param  array{version: int, number: int, hasil: int}  $version
     * @param  non-empty-list<LegacyRow>  $rows
     * @return array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}
     */
    private static function widen(?array $group, array $version, array $rows, LegacyRow $monevRow): array
    {
        $fallback = $monevRow->utcDateTime('updated_at') ?? $monevRow->utcDateTime('created_at') ?? CarbonImmutable::now();
        $times = array_map(static fn (LegacyRow $row): CarbonImmutable => $row->utcDateTime('updated_at') ?? $row->utcDateTime('created_at') ?? $fallback, $rows);
        $created = array_map(static fn (LegacyRow $row): CarbonImmutable => $row->utcDateTime('created_at') ?? $fallback, $rows);
        $group ??= ['number' => $version['number'], 'first' => min($created), 'last' => max($times), 'values' => []];

        return ['number' => $group['number'], 'first' => min($group['first'], ...$created), 'last' => max($group['last'], ...$times), 'values' => $group['values']];
    }

    private function report(FindingCode $code, LegacyRow $answer, string $detail): void
    {
        $this->context->report->add(new Finding(MigrateMonevScores::NAME, $code, 'answers', $answer->id(), $detail));
    }
}
