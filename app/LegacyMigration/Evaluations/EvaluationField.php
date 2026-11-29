<?php

namespace App\LegacyMigration\Evaluations;

/**
 * Satu field Form Evaluasi yang dibangkitkan dari v1; $type = nama field_types.
 */
final readonly class EvaluationField
{
    /**
     * @param  list<EvaluationOption>  $options
     */
    public function __construct(
        public string $type,
        public string $label,
        public ?string $description,
        public bool $required,
        public array $options,
    ) {}
}
