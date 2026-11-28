<?php

namespace App\LegacyMigration\Steps;

use App\Enums\DeadlineType;
use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\FormsV1\FileTypeLabels;
use App\LegacyMigration\FormsV1\FormV1Anchor;
use App\LegacyMigration\FormsV1\FormWriter;
use App\LegacyMigration\FormsV1\PhaseWriter;
use App\LegacyMigration\FormsV1\SubmissionFormV1;
use App\LegacyMigration\FormsV1\TypePlan;
use App\LegacyMigration\FormsV1\TypeUsage;
use App\LegacyMigration\FormsV1\V1Blueprint;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;

/**
 * Membangkitkan struktur Form v1: satu Form pengajuan dan satu tahap terbit (versi 1) per jenis
 * pengajuan v1, Form monev per siklus, dan satu Form Unggah Luaran bersama (BR-FE-28, ADR 0020).
 * `submission_types` sudah diarsipkan langkah skema; langkah ini mengarsipkan acuan monev dan file.
 */
final class MigrateFormsV1 implements Step
{
    public const NAME = 'form-v1';

    private const SUBMISSION_FORM = 'Pengajuan';

    private const MONEV_FORM = 'Monitoring Evaluasi Pengajuan';

    private const ARCHIVED = ['file_types', 'file_type_formats', 'monevs'];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $at = FormV1Anchor::read($context);
        $usages = TypeUsage::read($context, self::NAME);
        $forms = new FormWriter;
        $output = $forms->form('Unggah Luaran (v1)', self::MONEV_FORM, [['type' => 'textarea', 'label' => 'Keterangan Luaran', 'required' => false]], $at);

        $types = 0;
        $mapped = 0;
        foreach ($context->source->table('submission_types')->orderBy('id')->get() as $raw) {
            $types++;
            $original = LegacyRow::of('submission_types', $raw);
            if (RuleSkip::applies($context, self::NAME, $original)) {
                continue;
            }
            $row = $context->rules->apply($original);
            $this->writeType($context, new TypePlan($row->id(), trim($row->string('nama')), $usages[$row->id()], $output['access'], $at));
            $mapped++;
        }

        foreach (self::ARCHIVED as $table) {
            $rows = ArchivedRows::read($context, $table);
            if ($table === 'file_types') {
                $this->reportSuffixedLabels($context, $rows);
            }
        }
        $context->report->count(new RowCount(self::NAME, 'submission_types', $types, 'form_phases', $mapped));
    }

    /**
     * B30 a — nama jenis file yang kembar sesudah di-trim diberi akhiran id v1 di label field monev.
     *
     * @param  list<LegacyRow>  $fileTypes
     */
    private function reportSuffixedLabels(MigrationContext $context, array $fileTypes): void
    {
        $labels = FileTypeLabels::of($fileTypes);
        foreach ($fileTypes as $row) {
            if ($labels[$row->id()] !== trim($row->string('nama'))) {
                $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, 'file_types', $row->id(), 'nama jenis file ganda diberi akhiran id v1'));
            }
        }
    }

    private function writeType(MigrationContext $context, TypePlan $plan): void
    {
        [$name, $at] = [$plan->name, $plan->at];
        $forms = new FormWriter;
        $submission = $forms->form("Pengajuan {$name} (v1)", self::SUBMISSION_FORM, array_values(SubmissionFormV1::FIELDS), $at);
        $steps = [['access' => $submission['access'], 'phaseType' => 'Pengajuan', 'review' => true, 'kind' => DeadlineType::Submit, 'cycle' => null]];

        foreach (V1Blueprint::from($plan->usage)->cycles() as $cycle => $fileFields) {
            $fields = array_map(static fn ($field): array => ['type' => $field->isUrl ? 'url' : 'file', 'label' => $field->label, 'required' => false], $fileFields);
            $roman = substr(DeadlineType::cycleName($cycle), strlen('Monev '));
            $monev = $forms->form("Laporan Monev {$roman} {$name} (v1)", self::MONEV_FORM, $fields, $at);
            $steps[] = ['access' => $monev['access'], 'phaseType' => 'Evaluasi Pengajuan', 'review' => true, 'kind' => DeadlineType::Submit, 'cycle' => $cycle];
        }
        $steps[] = ['access' => $plan->outputAccess, 'phaseType' => 'Evaluasi Pengajuan', 'review' => false, 'kind' => DeadlineType::Output, 'cycle' => null];

        $phase = (new PhaseWriter)->phase("Tahap {$name} (v1)", $steps, $at);
        $context->ids->record('submission_types', $plan->typeId, 'forms', $submission['form']);
        $context->ids->record('submission_types', $plan->typeId, 'form_phases', $phase['phase']);
    }
}
