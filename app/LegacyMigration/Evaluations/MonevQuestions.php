<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateMonevEvaluations;

/**
 * Pertanyaan kuesioner v1 menjadi field Form Evaluasi: Text → textarea, Radio → radio, Checkbox → checkbox. Radio atau
 * Checkbox tanpa pilihan menjadi textarea supaya jawaban v1-nya tetap tersimpan; jenis lain dilewati.
 */
final class MonevQuestions
{
    private const TYPES = ['text' => 'textarea', 'radio' => 'radio', 'checkbox' => 'checkbox'];

    private const STEP = MigrateMonevEvaluations::NAME;

    public function __construct(
        private readonly MigrationContext $context,
        private readonly ColumnText $text,
        private readonly MonevRows $rows,
    ) {}

    /**
     * Keputusan builder 5 — keputusan admin v1 hanya sebagai keterangan, tidak wajib.
     */
    public static function result(): EvaluationField
    {
        return new EvaluationField('radio', 'Hasil Monev (v1)', 'Keputusan admin LPPM di SIMPAS v1. Tidak menghentikan siklus berikutnya.', false, [
            new EvaluationOption('Lolos', null, false), new EvaluationOption('Tidak Lolos', null, false),
        ]);
    }

    /**
     * @return list<MonevQuestion>
     */
    public function of(int $questionnaireId): array
    {
        $out = [];
        foreach ($this->rows->questions[$questionnaireId] ?? [] as $question) {
            $type = self::TYPES[strtolower($this->rows->questionTypes[$question->nullableInt('question_type_id') ?? 0] ?? '')] ?? null;
            if ($type === null) {
                $this->report($question, FindingCode::InvalidValue, 'jenis pertanyaan tidak dikenal, dilewati');

                continue;
            }
            $out[] = $this->question($question, $type);
        }

        return $out;
    }

    private function question(LegacyRow $question, string $type): MonevQuestion
    {
        $choices = $this->rows->choices[$question->id()] ?? [];
        if ($type !== 'textarea' && $choices === []) {
            $this->report($question, FindingCode::DerivedValue, 'pertanyaan pilihan tanpa pilihan menjadi isian teks');
            $type = 'textarea';
        }
        if ($type === 'textarea' && $choices !== []) {
            $this->report($question, FindingCode::InvalidValue, 'pertanyaan teks punya '.count($choices).' pilihan, pilihannya tidak dipindah');
            $choices = [];
        }
        $name = trim($question->string('pertanyaan'));
        $label = $this->text->fit($question, 'review_form_fields.label', $name);
        $labels = OptionLabels::fit($this->text, array_map(static fn (LegacyRow $row): array => ['row' => $row, 'label' => trim($row->string('keterangan'))], $choices));
        $options = array_map(static fn (string $choice): EvaluationOption => new EvaluationOption($choice, null, false), $labels);
        $field = new EvaluationField($type, $label, $label === $name ? null : $name, $question->nullableInt('is_required') === 1, $options);

        return new MonevQuestion($question->id(), $field, array_map(static fn (LegacyRow $row): int => $row->id(), $choices));
    }

    private function report(LegacyRow $question, FindingCode $code, string $detail): void
    {
        $this->context->report->add(new Finding(self::STEP, $code, 'questions', $question->id(), $detail));
    }
}
