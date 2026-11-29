<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\Evaluations\EvaluationFormWriter;
use App\LegacyMigration\Evaluations\EvaluationLink;
use App\LegacyMigration\Evaluations\ProposalBlueprint;
use App\LegacyMigration\Evaluations\ProposalVersion;
use App\LegacyMigration\FormsV1\FormV1Anchor;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Step;
use Carbon\CarbonImmutable;

/**
 * Rubrik penilaian proposal v1 menjadi satu Form Evaluasi berversi yang sudah terbit per jenis, ditautkan wajib ke
 * langkah pengajuan Form v1 (ADR 0019, keputusan builder 2-3). Waktunya jangkar Form v1, jadi lembar v1 tertua pun
 * menunjuk versi yang sudah terbit.
 */
final class MigrateProposalEvaluations implements Step
{
    public const NAME = 'evaluasi-proposal-v1';

    private CarbonImmutable $at;

    private int $fields = 0;

    private int $options = 0;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $this->at = FormV1Anchor::read($context);
        $text = new ColumnText($context, self::NAME);
        $names = self::typeNames($context);
        foreach (ProposalBlueprint::read($context, $text) as $type => $versions) {
            if (!isset($names[$type]) || $context->ids->find('submission_types', $type, 'forms') === null) {
                $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submission_types', $type, 'jenis tidak dimigrasikan, Form Evaluasi tidak ditulis'));

                continue;
            }
            $title = $text->fit(LegacyRow::of('submission_types', (object) ['id' => $type]), 'review_evaluation_forms.title', "Evaluasi Proposal {$names[$type]} (v1)");
            $this->writeType($context, $type, $title, $versions);
        }

        $context->report->count(new RowCount(self::NAME, 'evaluation_indicators', $context->source->count('evaluation_indicators'), 'review_form_fields', $this->fields));
        $context->report->count(new RowCount(self::NAME, 'scale_definitions', $context->source->count('scale_definitions'), 'review_form_field_options', $this->options));
    }

    /**
     * @param  list<ProposalVersion>  $versions
     */
    private function writeType(MigrationContext $context, int $type, string $title, array $versions): void
    {
        $writer = new EvaluationFormWriter;
        $form = $writer->form($title, $this->at);
        $context->ids->record('submission_types', $type, 'review_evaluation_forms', $form);
        $writer->attach(new EvaluationLink(FormV1Structure::forType($type)->submitStepId, $form, 1, true, true));

        foreach ($versions as $version) {
            $versionId = $writer->version($form, $version->number, $this->at);
            $components = [];
            $fields = [];
            $options = [];
            foreach ($version->indicators as $index => $indicator) {
                $written = $writer->field($versionId, $index + 1, $indicator->field, $this->at);
                $components[$indicator->componentId] = $versionId;
                $fields[$indicator->indicatorId] = $written['field'];
                $options += array_combine($indicator->scaleIds, $written['options']);
            }
            $context->ids->recordMany('evaluation_components', 'review_evaluation_form_versions', $components);
            $context->ids->recordMany('evaluation_indicators', 'review_form_fields', $fields);
            $context->ids->recordMany('scale_definitions', 'review_form_field_options', $options);
            $this->fields += count($fields);
            $this->options += count($options);
        }
    }

    /**
     * Nama jenis v1 sesudah berkas aturan; submission_types sudah diarsip langkah skema.
     *
     * @return array<int, string>
     */
    private static function typeNames(MigrationContext $context): array
    {
        $names = [];
        foreach ($context->source->table('submission_types')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('submission_types', $raw);
            if ($context->rules->skipReason('submission_types', $original->id()) === null) {
                $names[$original->id()] = trim($context->rules->apply($original)->string('nama'));
            }
        }

        return $names;
    }
}
