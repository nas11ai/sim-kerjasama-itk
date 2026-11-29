<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use Illuminate\Support\Facades\DB;

/**
 * Kamus untuk menilai monev v1, dibaca sekali: kuesioner tiap pertanyaan, (jenis, monev) tiap kuesioner, pilihan tiap
 * pertanyaan, jenis pengajuan v1, dan label opsi serta tipe field v2. Tabel kuesioner sudah diarsip langkah
 * evaluasi-monev-v1: dibaca saja, dengan berkas aturan tanpa temuan ulang.
 */
final class MonevLookups
{
    /**
     * @param  array<int, int>  $questionnaireOf  id pertanyaan => id kuesioner
     * @param  array<int, string>  $groupOf  id kuesioner => "jenis:monev"
     * @param  array<int, list<array{id: int, text: string}>>  $choices  id pertanyaan => pilihan urut id
     * @param  array<int, int>  $types  id pengajuan v1 => id jenis
     * @param  array<int, string>  $options  id opsi v2 => label
     * @param  array<int, string>  $fieldTypes  id field v2 => nama tipe
     */
    private function __construct(
        public readonly array $questionnaireOf,
        public readonly array $groupOf,
        public readonly array $choices,
        public readonly array $types,
        public readonly array $options,
        public readonly array $fieldTypes,
    ) {}

    public static function load(MigrationContext $context): self
    {
        return new self(
            self::column($context, 'questions', 'questionnaire_form_id'),
            self::groups($context),
            self::choices($context),
            self::column($context, 'submissions', 'submission_type_id'),
            self::v2('review_form_field_options', 'label'),
            self::fieldTypes(),
        );
    }

    /**
     * @return array<int, int> id baris => nilai kolom (kosong = 0)
     */
    private static function column(MigrationContext $context, string $table, string $column): array
    {
        $out = [];
        foreach (self::rows($context, $table) as $row) {
            $out[$row->id()] = $row->nullableInt($column) ?? 0;
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    private static function groups(MigrationContext $context): array
    {
        $out = [];
        foreach (self::rows($context, 'questionnaire_forms') as $questionnaire) {
            $out[$questionnaire->id()] = self::group($questionnaire->nullableInt('submission_type_id') ?? 0, $questionnaire->nullableInt('monev_id') ?? 0);
        }

        return $out;
    }

    /**
     * @return array<int, list<array{id: int, text: string}>>
     */
    private static function choices(MigrationContext $context): array
    {
        $out = [];
        foreach (self::rows($context, 'choices') as $choice) {
            $out[$choice->nullableInt('question_id') ?? 0][] = ['id' => $choice->id(), 'text' => trim($choice->nullableString('keterangan') ?? '')];
        }

        return $out;
    }

    public static function group(int $typeId, int $monevId): string
    {
        return "{$typeId}:{$monevId}";
    }

    /**
     * @return list<LegacyRow>
     */
    private static function rows(MigrationContext $context, string $table): array
    {
        $out = [];
        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of($table, $raw);
            if ($context->rules->skipReason($table, $original->id()) === null) {
                $out[] = $context->rules->apply($original);
            }
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    private static function v2(string $table, string $column): array
    {
        $out = [];
        foreach (DB::table($table)->get(['id', $column]) as $raw) {
            $row = LegacyRow::of($table, $raw);
            $out[$row->id()] = $row->string($column);
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    private static function fieldTypes(): array
    {
        $out = [];
        foreach (DB::table('review_form_fields')->join('field_types', 'field_types.id', '=', 'review_form_fields.field_type_id')->get(['review_form_fields.id as id', 'field_types.name as name']) as $raw) {
            $row = LegacyRow::of('review_form_fields', $raw);
            $out[$row->id()] = $row->string('name');
        }

        return $out;
    }
}
