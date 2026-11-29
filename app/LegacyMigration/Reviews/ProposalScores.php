<?php

namespace App\LegacyMigration\Reviews;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateReviews;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Skor v1 satu kursi (satu skala terpilih per indikator) sebagai jawaban lembar per versi Form Evaluasi. Skala
 * dipetakan ke opsinya (langkah evaluasi-proposal-v1); field dan versinya dibaca dari opsi itu. Nilainya nilai opsi,
 * atau labelnya bila opsi tanpa nilai, sama dengan yang dikirim layar isi evaluasi.
 */
final class ProposalScores
{
    /**
     * @param  array<int, array{value: string, field: int, version: int, number: int}>  $options  id opsi =>
     */
    private function __construct(
        private readonly MigrationContext $context,
        private readonly array $options,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $options = [];
        $rows = DB::table('review_form_field_options')
            ->join('review_form_fields', 'review_form_fields.id', '=', 'review_form_field_options.review_form_field_id')
            ->join('review_evaluation_form_versions', 'review_evaluation_form_versions.id', '=', 'review_form_fields.review_evaluation_form_version_id')
            ->get(['review_form_field_options.id as id', 'review_form_field_options.label as label', 'review_form_field_options.value as value',
                'review_form_fields.id as field', 'review_evaluation_form_versions.id as version', 'review_evaluation_form_versions.number as number']);
        foreach ($rows as $raw) {
            $option = LegacyRow::of('review_form_field_options', $raw);
            $options[$option->id()] = [
                'value' => $option->nullableString('value') ?? $option->string('label'),
                'field' => $option->int('field'), 'version' => $option->int('version'), 'number' => $option->int('number'),
            ];
        }

        return new self($context, $options);
    }

    /**
     * @param  list<LegacyRow>  $evaluations  baris submission_evaluations satu kursi, urut id
     * @return array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}> id versi =>
     */
    public function of(array $evaluations, CarbonImmutable $fallback): array
    {
        $out = [];
        $chosen = [];
        foreach ($evaluations as $row) {
            $option = $this->optionOf($row);
            if ($option === null) {
                continue;
            }
            [$version, $field] = [$option['version'], $option['field']];
            if (isset($chosen[$version][$field])) {
                $this->report(FindingCode::DuplicateRow, $chosen[$version][$field], 'indikator dinilai lagi, skala terakhir dipakai');
            }
            $chosen[$version][$field] = $row->id();
            $at = $row->utcDateTime('created_at') ?? $row->utcDateTime('updated_at') ?? $fallback;
            $out[$version] = self::widen($out[$version] ?? null, $option, $at);
        }

        return $out;
    }

    /**
     * @param  array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}|null  $group
     * @param  array{value: string, field: int, version: int, number: int}  $option
     * @return array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}
     */
    private static function widen(?array $group, array $option, CarbonImmutable $at): array
    {
        $group ??= ['number' => $option['number'], 'first' => $at, 'last' => $at, 'values' => []];
        $group['first'] = $at->lt($group['first']) ? $at : $group['first'];
        $group['last'] = $at->gt($group['last']) ? $at : $group['last'];
        $group['values'][$option['field']] = $option['value'];

        return $group;
    }

    /**
     * @return array{value: string, field: int, version: int, number: int}|null
     */
    private function optionOf(LegacyRow $row): ?array
    {
        $scale = $row->nullableInt('scale_definition_id');
        $option = $scale === null ? null : $this->context->ids->find('scale_definitions', $scale, 'review_form_field_options');
        if ($option === null || !isset($this->options[$option])) {
            $this->report(FindingCode::OrphanReference, $row->id(), 'skala tidak dipetakan ke opsi Form Evaluasi, skor dilewati');

            return null;
        }

        return $this->options[$option];
    }

    private function report(FindingCode $code, int $id, string $detail): void
    {
        $this->context->report->add(new Finding(MigrateReviews::NAME, $code, 'submission_evaluations', $id, $detail));
    }
}
