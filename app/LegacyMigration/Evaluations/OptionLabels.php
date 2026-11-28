<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;

/**
 * Label opsi satu field yang muat di kolom dan tetap berbeda: label yang kembar sesudah dipotong mendapat akhiran id v1
 * barisnya, supaya reviewer dan pembaca skor bisa membedakannya.
 */
final class OptionLabels
{
    private const TARGET = 'review_form_field_options.label';

    /**
     * @param  list<array{row: LegacyRow, label: string}>  $options
     * @return list<string> sejajar $options
     */
    public static function fit(ColumnText $text, array $options): array
    {
        $length = $text->length(self::TARGET);
        $cut = static fn (string $label): string => $length === null ? $label : mb_substr($label, 0, $length);
        $counts = array_count_values(array_map(static fn (array $option): string => $cut($option['label']), $options));

        $labels = [];
        foreach ($options as $option) {
            if ($counts[$cut($option['label'])] <= 1) {
                $labels[] = $text->fit($option['row'], self::TARGET, $option['label']);

                continue;
            }
            $suffix = " (v1 #{$option['row']->id()})";
            $labels[] = $text->fit($option['row'], self::TARGET, $option['label'], mb_strlen($suffix)).$suffix;
        }

        return $labels;
    }
}
