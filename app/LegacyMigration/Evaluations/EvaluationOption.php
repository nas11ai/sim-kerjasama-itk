<?php

namespace App\LegacyMigration\Evaluations;

/**
 * Satu opsi field Form Evaluasi. Opsi pensiun tetap ditulis (terhapus lunak) supaya jawaban lama terbaca.
 */
final readonly class EvaluationOption
{
    public function __construct(
        public string $label,
        public ?string $value,
        public bool $retired,
    ) {}
}
