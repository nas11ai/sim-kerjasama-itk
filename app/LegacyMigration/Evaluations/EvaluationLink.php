<?php

namespace App\LegacyMigration\Evaluations;

/**
 * Tautan satu Form Evaluasi ke satu langkah tahap (baris step_evaluation_forms).
 */
final readonly class EvaluationLink
{
    public function __construct(
        public int $stepId,
        public int $formId,
        public int $order,
        public bool $required,
        public bool $active,
    ) {}
}
