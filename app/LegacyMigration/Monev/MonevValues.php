<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateMonevScores;

/**
 * Nilai satu field dari jawaban v1 satu pertanyaan. Text dan Radio: jawaban ber-id terbesar menang. Radio menyimpan label
 * opsi yang teksnya sama dengan jawaban v1. Checkbox v1 dipisah ";" (kadang tersebar di beberapa baris): pilihannya
 * disimpan sebagai larik JSON, sehingga pilihan yang teksnya memuat koma tetap satu pilihan.
 */
final class MonevValues
{
    public function __construct(
        private readonly MigrationContext $context,
        private readonly MonevLookups $lookups,
    ) {}

    /**
     * @param  non-empty-list<LegacyRow>  $rows  jawaban satu pertanyaan satu baris monev, urut id
     */
    public function of(string $type, int $questionId, array $rows): string
    {
        if ($type === 'checkbox') {
            return $this->checkbox($questionId, $rows);
        }
        $last = array_pop($rows);
        foreach ($rows as $older) {
            $this->report(FindingCode::DuplicateRow, $older, 'pertanyaan dijawab lagi, jawaban terakhir dipakai');
        }
        $text = trim($last->nullableString('jawaban') ?? '');
        if ($type !== 'radio') {
            return $text;
        }

        return $this->label($questionId, $text) ?? $this->unmatched($last, $text);
    }

    /**
     * @param  non-empty-list<LegacyRow>  $rows
     */
    private function checkbox(int $questionId, array $rows): string
    {
        $chosen = self::chosen($rows);
        $known = [];
        foreach ($this->lookups->choices[$questionId] ?? [] as $choice) {
            if (isset($chosen[$choice['text']])) {
                $known[] = $this->label($questionId, $choice['text']) ?? $choice['text'];
                unset($chosen[$choice['text']]);
            }
        }

        return json_encode([...$known, ...array_map('strval', array_keys($chosen))], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  non-empty-list<LegacyRow>  $rows
     * @return array<string, true> teks pilihan unik, urut kemunculan
     */
    private static function chosen(array $rows): array
    {
        $chosen = [];
        foreach ($rows as $row) {
            foreach (explode(';', $row->nullableString('jawaban') ?? '') as $part) {
                $part = trim($part);
                $part === '' || $chosen[$part] = true;
            }
        }

        return $chosen;
    }

    /**
     * Label opsi v2 dari pilihan v1 yang teksnya sama; label v2 bisa terpotong atau berakhiran id.
     */
    private function label(int $questionId, string $text): ?string
    {
        foreach ($this->lookups->choices[$questionId] ?? [] as $choice) {
            if ($choice['text'] !== $text) {
                continue;
            }
            $option = $this->context->ids->find('choices', $choice['id'], 'review_form_field_options');

            return $option === null ? null : ($this->lookups->options[$option] ?? null);
        }

        return null;
    }

    private function unmatched(LegacyRow $answer, string $text): string
    {
        $this->report(FindingCode::InvalidValue, $answer, 'jawaban radio tidak cocok dengan pilihan, disimpan apa adanya');

        return $text;
    }

    private function report(FindingCode $code, LegacyRow $answer, string $detail): void
    {
        $this->context->report->add(new Finding(MigrateMonevScores::NAME, $code, 'answers', $answer->id(), $detail));
    }
}
