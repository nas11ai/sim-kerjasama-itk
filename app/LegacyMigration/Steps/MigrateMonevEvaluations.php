<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\Evaluations\EvaluationFormWriter;
use App\LegacyMigration\Evaluations\EvaluationLink;
use App\LegacyMigration\Evaluations\MonevBlueprint;
use App\LegacyMigration\Evaluations\MonevEvaluation;
use App\LegacyMigration\Evaluations\MonevQuestions;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Step;

/**
 * Kuesioner monev v1 menjadi Form Evaluasi berversi yang sudah terbit, satu per (jenis, monev), dipasang di langkah
 * siklusnya (keputusan builder 4-5). Di tiap langkah hanya Form monev aktif terbaru yang wajib, supaya reviewer siklus
 * baru mendapat satu lembar wajib, bukan semua kuesioner v1.
 */
final class MigrateMonevEvaluations implements Step
{
    public const NAME = 'evaluasi-monev-v1';

    /** @var array{versions: int, fields: int, options: int} */
    private array $written = ['versions' => 0, 'fields' => 0, 'options' => 0];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $writer = new EvaluationFormWriter;
        $links = [];
        foreach (MonevBlueprint::read($context, new ColumnText($context, self::NAME)) as $evaluation) {
            $step = $this->stepOf($context, $evaluation);
            if ($step !== null) {
                $links[$step][$evaluation->monevId] = ['form' => $this->write($context, $writer, $evaluation), 'active' => $evaluation->active];
            }
        }
        foreach ($links as $step => $forms) {
            $this->attach($writer, $step, $forms);
        }

        foreach (['questionnaire_forms' => 'versions', 'questions' => 'fields', 'choices' => 'options'] as $source => $key) {
            $target = ['versions' => 'review_evaluation_form_versions', 'fields' => 'review_form_fields', 'options' => 'review_form_field_options'][$key];
            $context->report->count(new RowCount(self::NAME, $source, $context->source->count($source), $target, $this->written[$key]));
        }
    }

    private function stepOf(MigrationContext $context, MonevEvaluation $evaluation): ?int
    {
        $step = $context->ids->find('submission_types', $evaluation->typeId, 'forms') === null
            ? null
            : (FormV1Structure::forType($evaluation->typeId)->monev[$evaluation->cycle]['step'] ?? null);
        if ($step === null) {
            foreach ($evaluation->versions as $version) {
                $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'questionnaire_forms', $version->questionnaireId, 'siklus Form v1 jenis ini tidak ada, dilewati'));
            }
        }

        return $step;
    }

    private function write(MigrationContext $context, EvaluationFormWriter $writer, MonevEvaluation $evaluation): int
    {
        $form = $writer->form($evaluation->title, $evaluation->versions[0]->at);
        foreach ($evaluation->versions as $version) {
            $versionId = $writer->version($form, $version->number, $version->at);
            $fields = [];
            $options = [];
            foreach ($version->questions as $index => $question) {
                $written = $writer->field($versionId, $index + 1, $question->field, $version->at);
                $fields[$question->questionId] = $written['field'];
                $options += array_combine($question->choiceIds, $written['options']);
            }
            $result = $writer->field($versionId, count($version->questions) + 1, MonevQuestions::result(), $version->at);
            $context->ids->record('questionnaire_forms', $version->questionnaireId, 'review_evaluation_form_versions', $versionId);
            $context->ids->record('questionnaire_forms', $version->questionnaireId, 'review_form_fields', $result['field']);
            $context->ids->recordMany('questions', 'review_form_fields', $fields);
            $context->ids->recordMany('choices', 'review_form_field_options', $options);
            $this->written['versions']++;
            $this->written['fields'] += count($fields);
            $this->written['options'] += count($options);
        }

        return $form;
    }

    /**
     * Urut id monev; hanya monev aktif ber-id terbesar yang wajib (keputusan builder 4).
     *
     * @param  array<int, array{form: int, active: bool}>  $forms  id monev v1 =>
     */
    private function attach(EvaluationFormWriter $writer, int $step, array $forms): void
    {
        ksort($forms);
        $active = array_keys(array_filter($forms, static fn (array $form): bool => $form['active']));
        $newest = $active === [] ? null : max($active);
        $order = 0;
        foreach ($forms as $monev => $form) {
            $writer->attach(new EvaluationLink($step, $form['form'], ++$order, $monev === $newest, $form['active']));
        }
    }
}
