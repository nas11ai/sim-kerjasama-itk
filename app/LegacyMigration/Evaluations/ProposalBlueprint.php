<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateProposalEvaluations;

/**
 * Form Evaluasi proposal per jenis v1 (keputusan builder 2-3): versi 1 = komponen Tidak Aktif, versi berikutnya =
 * komponen Aktif; satu field radio per indikator. Field wajib hanya bila komponen dan indikatornya Aktif dan versinya
 * memuat satu skema; komponen per skema (BIMA) diberi akhiran nama skema dan tidak wajib.
 */
final class ProposalBlueprint
{
    private function __construct(
        private readonly MigrationContext $context,
        private readonly ColumnText $text,
        private readonly ProposalRows $rows,
    ) {}

    /**
     * @return array<int, list<ProposalVersion>> id jenis v1 => versi, hanya jenis yang punya komponen
     */
    public static function read(MigrationContext $context, ColumnText $text): array
    {
        $blueprint = new self($context, $text, ProposalRows::load($context));
        $generations = [];
        foreach ($blueprint->rows->components as $component) {
            $active = $blueprint->rows->active('evaluation_component_statuses', $component->nullableInt('evaluation_component_status_id'));
            $generations[$component->int('submission_type_id')][$active ? 1 : 0][] = $component;
        }
        ksort($generations);

        $out = [];
        foreach ($generations as $type => $byGeneration) {
            ksort($byGeneration);
            $number = 0;
            foreach ($byGeneration as $components) {
                $out[$type][] = new ProposalVersion(++$number, $blueprint->indicators($components));
            }
        }

        return $out;
    }

    /**
     * @param  list<LegacyRow>  $components  satu generasi satu jenis, urut id
     * @return list<ProposalIndicator>
     */
    private function indicators(array $components): array
    {
        $schemes = array_unique(array_map(static fn (LegacyRow $row): int => $row->nullableInt('scheme_id') ?? 0, $components));
        $perScheme = count($schemes) > 1;

        $out = [];
        foreach ($components as $component) {
            foreach ($this->rows->indicators[$component->id()] ?? [] as $indicator) {
                $scales = $this->rows->scales[$indicator->id()] ?? [];
                if ($scales === []) {
                    $this->context->report->add(new Finding(MigrateProposalEvaluations::NAME, FindingCode::InvalidValue, 'evaluation_indicators', $indicator->id(), 'indikator tanpa skala, dilewati'));

                    continue;
                }
                $out[] = $this->indicator($component, $indicator, $scales, $perScheme);
            }
        }

        return $out;
    }

    /**
     * @param  list<LegacyRow>  $scales
     */
    private function indicator(LegacyRow $component, LegacyRow $indicator, array $scales, bool $perScheme): ProposalIndicator
    {
        $name = trim($indicator->string('nama'));
        $scheme = $component->nullableInt('scheme_id');
        $suffix = $perScheme && $scheme !== null ? " ({$this->rows->schemeName($scheme)})" : '';
        $required = !$perScheme
            && $this->rows->active('evaluation_component_statuses', $component->nullableInt('evaluation_component_status_id'))
            && $this->rows->active('evaluation_indicator_statuses', $indicator->nullableInt('evaluation_indicator_status_id'));
        [$options, $scaleIds] = $this->options($scales);
        $field = new EvaluationField(
            'radio',
            $this->text->fit($indicator, 'review_form_fields.label', $name, mb_strlen($suffix)).$suffix,
            trim($component->string('nama')).": {$name}",
            $required,
            $options,
        );

        return new ProposalIndicator($component->id(), $indicator->id(), $field, $scaleIds);
    }

    /**
     * Urut nilai skala lalu id; nilai hanya diisi bila semua nilai di indikator ini berbeda.
     *
     * @param  list<LegacyRow>  $scales
     * @return array{0: list<EvaluationOption>, 1: list<int>}
     */
    private function options(array $scales): array
    {
        usort($scales, static fn (LegacyRow $a, LegacyRow $b): int => [(float) $a->nullableString('nilai_skala'), $a->id()] <=> [(float) $b->nullableString('nilai_skala'), $b->id()]);
        $values = array_map(static fn (LegacyRow $row): string => trim($row->nullableString('nilai_skala') ?? ''), $scales);
        $distinct = count(array_unique($values)) === count($values);
        $labels = OptionLabels::fit($this->text, array_map(static fn (LegacyRow $row): array => ['row' => $row, 'label' => self::scaleLabel($row)], $scales));

        $options = [];
        foreach ($scales as $index => $scale) {
            $retired = $scale->utcDateTime('deleted_at') !== null
                || !$this->rows->active('scale_definition_statuses', $scale->nullableInt('scale_definition_status_id'));
            $options[] = new EvaluationOption($labels[$index], $distinct && $values[$index] !== '' ? $values[$index] : null, $retired);
        }

        return [$options, array_map(static fn (LegacyRow $row): int => $row->id(), $scales)];
    }

    /**
     * "{nama_skala} ({nilai_skala}): {definisi}" (keputusan builder 3).
     */
    private static function scaleLabel(LegacyRow $scale): string
    {
        $value = trim($scale->nullableString('nilai_skala') ?? '');
        $definition = trim($scale->nullableString('definisi') ?? '');
        $label = trim($scale->nullableString('nama_skala') ?? '').($value === '' ? '' : " ({$value})");

        return $definition === '' ? $label : "{$label}: {$definition}";
    }
}
