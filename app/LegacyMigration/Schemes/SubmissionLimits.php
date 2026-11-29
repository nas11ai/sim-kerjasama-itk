<?php

namespace App\LegacyMigration\Schemes;

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Rupiah;
use InvalidArgumentException;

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
            $original = LegacyRow::of('submissions', $raw);
            // Pelaporan baris yang dilewati dan diperbaiki jadi urusan langkah pengajuan (MIG-3); di sini diam.
            if ($context->rules->skipReason($original->table(), $original->id()) !== null) {
                continue;
            }
            $row = $context->rules->apply($original);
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
     * total_dana v1 bisa '15000000.00' (lihat Rupiah).
     */
    private static function rupiah(LegacyRow $row): int
    {
        $text = $row->nullableString('total_dana');
        if ($text === null || $text === '') {
            return 0;
        }

        try {
            return Rupiah::parse($text);
        } catch (InvalidArgumentException $e) {
            throw InvalidLegacyValue::in($row->table(), $row->id(), 'total_dana', $e->getMessage());
        }
    }
}
