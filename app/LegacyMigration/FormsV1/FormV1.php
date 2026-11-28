<?php

namespace App\LegacyMigration\FormsV1;

/**
 * Struktur Form v1 satu jenis pengajuan, dibaca kembali dari database v2.
 */
final readonly class FormV1
{
    /**
     * @param  array<string, int>  $fieldIds  kunci SubmissionFormV1::FIELDS => id form_fields
     * @param  array<int, array{step: int, form: int, fields: array<int, int>, labels: list<array{form_field_id: int, type: string, label: string, options: list<never>}>}>  $monev  siklus => langkah, Form, (id file type v1 => id field), label Form monev
     * @param  list<array{form_field_id: int, type: string, label: string, options: list<never>}>  $labels  bentuk FieldLabelSnapshot (BR-FE-35)
     */
    public function __construct(
        public int $formId,
        public int $phaseId,
        public int $versionId,
        public int $submitStepId,
        public int $outputStepId,
        public array $fieldIds,
        public array $monev,
        public array $labels,
    ) {}
}
