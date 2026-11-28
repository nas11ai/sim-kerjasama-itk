<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\FormsV1\FormWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menulis Form Evaluasi berversi yang sudah terbit lewat query builder (ADR 0019, ADR 0020 butir 2: tanpa Action,
 * event, atau Model::create()). Versi terbit tidak pernah diubah lagi (BR-REV-17).
 */
final class EvaluationFormWriter
{
    public function form(string $title, CarbonImmutable $at): int
    {
        return DB::table('review_evaluation_forms')->insertGetId([
            'title' => $title, 'description' => FormWriter::DESCRIPTION, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    public function version(int $formId, int $number, CarbonImmutable $at): int
    {
        return DB::table('review_evaluation_form_versions')->insertGetId([
            'review_evaluation_form_id' => $formId, 'number' => $number, 'published_by' => null, 'published_at' => $at,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /**
     * @return array{field: int, options: list<int>} id field dan id opsinya, sejajar $field->options
     */
    public function field(int $versionId, int $order, EvaluationField $field, CarbonImmutable $at): array
    {
        $fieldId = DB::table('review_form_fields')->insertGetId([
            'review_evaluation_form_version_id' => $versionId, 'field_type_id' => FormWriter::referenceId('field_types', $field->type),
            'label' => $field->label, 'description' => $field->description, 'is_required' => $field->required, 'order' => $order,
            'validation_rules' => null, 'created_at' => $at, 'updated_at' => $at,
        ]);

        $options = [];
        foreach ($field->options as $index => $option) {
            $options[] = DB::table('review_form_field_options')->insertGetId([
                'review_form_field_id' => $fieldId, 'label' => $option->label, 'value' => $option->value, 'order' => $index + 1,
                'created_at' => $at, 'updated_at' => $at, 'deleted_at' => $option->retired ? $at : null,
            ]);
        }

        return ['field' => $fieldId, 'options' => $options];
    }

    public function attach(EvaluationLink $link): void
    {
        DB::table('step_evaluation_forms')->insert([
            'form_phase_detail_id' => $link->stepId, 'review_evaluation_form_id' => $link->formId, 'is_required' => $link->required,
            'is_active' => $link->active, 'order' => $link->order, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
