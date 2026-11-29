<?php

namespace App\LegacyMigration\Evaluations;

/**
 * Satu indikator v1 sebagai field radio; $scaleIds sejajar $field->options.
 */
final readonly class ProposalIndicator
{
    /**
     * @param  list<int>  $scaleIds
     */
    public function __construct(
        public int $componentId,
        public int $indicatorId,
        public EvaluationField $field,
        public array $scaleIds,
    ) {}
}
