<?php

namespace App\LegacyMigration\Schemes;

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Batas terbesar per skema v1, dibaca dari pengajuannya (Keputusan builder 6). Maksimum
 * dihitung di PHP, bukan SQL MAX, supaya kolom teks di fixture dan di MariaDB berperilaku sama.
 */
final class SubmissionLimits
{
    /**
     * @return array<int, array{max_budget: int, max_members: int}>
     */
    public static function bySchemeId(MigrationContext $context): array
    {
        $derived = [];
        $submissions = $context->source->table('submissions')->orderBy('id')->get(['id', 'scheme_id', 'total_dana', 'jumlah_anggota']);

        foreach ($submissions as $raw) {
            $row = LegacyRow::of('submissions', $raw);
            $schemeId = $row->nullableInt('scheme_id');
            if ($schemeId === null) {
                continue;
            }

            $current = $derived[$schemeId] ?? ['max_budget' => 1, 'max_members' => 1];
            $derived[$schemeId] = [
                'max_budget' => max($current['max_budget'], self::rupiah($row)),
                'max_members' => max($current['max_members'], $row->nullableInt('jumlah_anggota') ?? 0),
            ];
        }

        return $derived;
    }

    /**
     * total_dana v1 bisa '15000000.00'. Pecahan bukan nol ditolak: rupiah v2 bilangan bulat.
     */
    private static function rupiah(LegacyRow $row): int
    {
        $text = $row->nullableString('total_dana');
        if ($text === null || $text === '') {
            return 0;
        }
        if (preg_match('/\A0*(\d+)(?:\.0+)?\z/', $text, $match) !== 1) {
            throw InvalidLegacyValue::in($row->table(), $row->id(), 'total_dana', 'bukan rupiah bulat');
        }
        if ((string) (int) $match[1] !== $match[1]) {
            throw InvalidLegacyValue::in($row->table(), $row->id(), 'total_dana', 'di luar jangkauan bilangan bulat');
        }

        return (int) $match[1];
    }
}
