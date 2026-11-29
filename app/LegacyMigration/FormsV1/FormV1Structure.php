<?php

namespace App\LegacyMigration\FormsV1;

use App\LegacyMigration\Exceptions\MissingMapping;
use App\LegacyMigration\LegacyRow;
use Illuminate\Support\Facades\DB;

/**
 * Membaca kembali struktur Form v1 yang ditulis langkah form-v1. Field monev dikenali dari label FileTypeLabels
 * (dibaca dari arsip `file_types`, dipakai langkah pengajuan dan MIG-4).
 */
final class FormV1Structure
{
    private const COLUMN_BACKED = ['scheme_selector', 'trl_selector'];

    public static function forType(int $v1SubmissionTypeId): FormV1
    {
        $formId = self::mapped($v1SubmissionTypeId, 'forms');
        $phaseId = self::mapped($v1SubmissionTypeId, 'form_phases');
        $version = DB::table('form_phase_versions')->where('form_phase_id', $phaseId)->where('number', 1)->first(['id']);
        $versionId = $version === null
            ? throw MissingMapping::for('submission_types', $v1SubmissionTypeId, 'form_phase_versions')
            : LegacyRow::of('form_phase_versions', $version)->id();

        $steps = self::steps($versionId);
        $first = $steps[0] ?? throw MissingMapping::for('submission_types', $v1SubmissionTypeId, 'form_phase_details');
        $monev = [];
        foreach ($steps as $step) {
            if ($step['cycle'] !== null) {
                $monev[$step['cycle']] = ['step' => $step['id'], 'form' => $step['form'], 'fields' => self::monevFields($step['form']), 'labels' => self::labels($step['form'])];
            }
        }
        [$fieldIds, $labels] = self::submissionFields($formId);

        return new FormV1($formId, $phaseId, $versionId, $first['id'], $steps[count($steps) - 1]['id'], $fieldIds, $monev, $labels);
    }

    /**
     * @return list<array{id: int, form: int, cycle: ?int}>
     */
    private static function steps(int $versionId): array
    {
        $rows = DB::table('form_phase_details')
            ->join('form_access_controls', 'form_access_controls.id', '=', 'form_phase_details.form_access_control_id')
            ->where('form_phase_details.form_phase_version_id', $versionId)
            ->orderBy('form_phase_details.order')
            ->get(['form_phase_details.id as id', 'form_access_controls.form_id as form_id', 'form_phase_details.deadline_cycle as cycle']);

        $steps = [];
        foreach ($rows as $raw) {
            $row = LegacyRow::of('form_phase_details', $raw);
            $steps[] = ['id' => $row->id(), 'form' => $row->int('form_id'), 'cycle' => $row->nullableInt('cycle')];
        }

        return $steps;
    }

    private static function mapped(int $typeId, string $target): int
    {
        $row = DB::table('legacy_id_maps')
            ->where('source_table', 'submission_types')->where('source_id', $typeId)->where('target_table', $target)
            ->first(['target_id']);

        return $row === null
            ? throw MissingMapping::for('submission_types', $typeId, $target)
            : LegacyRow::of('legacy_id_maps', $row)->int('target_id');
    }

    /**
     * @return array{0: array<string, int>, 1: list<array{form_field_id: int, type: string, label: string, options: list<never>}>}
     */
    private static function submissionFields(int $formId): array
    {
        $keys = array_flip(array_column(SubmissionFormV1::FIELDS, 'label'));
        $names = array_keys(SubmissionFormV1::FIELDS);
        $ids = [];
        foreach (self::fields($formId) as $field) {
            $ids[$names[$keys[$field['label']]]] = $field['id'];
        }

        return [$ids, self::labels($formId)];
    }

    /**
     * BR-FE-35 — bentuk FieldLabelSnapshot; field Form v1 tidak punya opsi.
     *
     * @return list<array{form_field_id: int, type: string, label: string, options: list<never>}>
     */
    private static function labels(int $formId): array
    {
        $labels = [];
        foreach (self::fields($formId) as $field) {
            if (in_array($field['type'], self::COLUMN_BACKED, true)) {
                continue;
            }
            $labels[] = ['form_field_id' => $field['id'], 'type' => $field['type'], 'label' => $field['label'], 'options' => []];
        }

        return $labels;
    }

    /**
     * @return array<int, int> id jenis file v1 => id field
     */
    private static function monevFields(int $formId): array
    {
        $rows = [];
        foreach (DB::table('legacy_records')->where('source_table', 'file_types')->orderBy('source_id')->get(['source_id', 'payload']) as $record) {
            $row = LegacyRow::of('legacy_records', $record);
            $payload = json_decode($row->string('payload'), true, flags: JSON_THROW_ON_ERROR);
            $name = is_array($payload) && is_string($payload['nama'] ?? null) ? $payload['nama'] : '';
            $rows[] = LegacyRow::of('file_types', (object) ['id' => $row->int('source_id'), 'nama' => $name]);
        }
        // B30 a — label yang sama dengan penulis Form monev, jadi nama kembar tetap ke field masing-masing.
        $fileTypes = array_flip(FileTypeLabels::of($rows));

        $out = [];
        foreach (self::fields($formId) as $field) {
            if (isset($fileTypes[$field['label']])) {
                $out[$fileTypes[$field['label']]] = $field['id'];
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * @return list<array{id: int, label: string, type: string}>
     */
    private static function fields(int $formId): array
    {
        $out = [];
        $rows = DB::table('form_fields')
            ->join('field_types', 'field_types.id', '=', 'form_fields.field_type_id')
            ->where('form_fields.form_id', $formId)
            ->orderBy('form_fields.order')
            ->get(['form_fields.id as id', 'form_fields.label as label', 'field_types.name as type']);
        foreach ($rows as $row) {
            $field = LegacyRow::of('form_fields', $row);
            $out[] = ['id' => $field->id(), 'label' => $field->string('label'), 'type' => $field->string('type')];
        }

        return $out;
    }
}
