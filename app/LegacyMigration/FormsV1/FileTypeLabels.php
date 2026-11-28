<?php

namespace App\LegacyMigration\FormsV1;

use App\LegacyMigration\LegacyRow;

/**
 * Label field monev per jenis file v1. Penulis Form monev dan pembaca balik strukturnya memakai label yang sama, jadi
 * dua jenis file yang namanya sama sesudah di-trim harus tetap berbeda: keduanya diberi akhiran id v1 (B30 a).
 */
final class FileTypeLabels
{
    /**
     * @param  iterable<LegacyRow>  $fileTypes  baris file_types v1
     * @return array<int, string> id jenis file v1 => label
     */
    public static function of(iterable $fileTypes): array
    {
        $names = [];
        foreach ($fileTypes as $row) {
            $names[$row->id()] = trim($row->string('nama'));
        }
        $counts = array_count_values($names);

        $labels = [];
        foreach ($names as $id => $name) {
            $labels[$id] = $counts[$name] > 1 ? "{$name} (v1 #{$id})" : $name;
        }

        return $labels;
    }
}
