<?php

namespace App\LegacyMigration\Evaluations;

/**
 * Satu pertanyaan kuesioner v1 sebagai field; $choiceIds sejajar $field->options.
 */
final readonly class MonevQuestion
{
    /**
     * @param  list<int>  $choiceIds
     */
    public function __construct(
        public int $questionId,
        public EvaluationField $field,
        public array $choiceIds,
    ) {}
}
