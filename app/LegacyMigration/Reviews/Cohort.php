<?php

namespace App\LegacyMigration\Reviews;

/**
 * Kohort pakuan versi Form Evaluasi: (periode, langkah, Form), kunci unik evaluation_form_pins (BR-REV-18).
 */
final readonly class Cohort
{
    public function __construct(
        public int $periodId,
        public int $stepId,
        public int $formId,
    ) {}

    public function key(): string
    {
        return "{$this->periodId}:{$this->stepId}:{$this->formId}";
    }
}
