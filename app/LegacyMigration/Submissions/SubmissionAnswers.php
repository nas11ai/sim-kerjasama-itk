<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Rupiah;
use InvalidArgumentException;

/**
 * Isian Form pengajuan v1 dari satu baris `submissions`. Skema tidak pernah menjadi isian (kolom, BR-SCH-09).
 */
final class SubmissionAnswers
{
    private const TEXT = [
        'judul' => 'judul_penelitian', 'abstrak' => 'abstrak', 'kata_kunci' => 'kata_kunci', 'judul_en' => 'judul_penelitian_english',
        'abstrak_en' => 'abstrak_english', 'kata_kunci_en' => 'kata_kunci_english', 'telepon' => 'nomor_telepon',
    ];

    private const MONEY = ['total_dana' => 'total_dana', 'dana_pribadi' => 'dana_pribadi', 'dana_lain' => 'dana_lain'];

    private const ZERO_IS_BLANK = ['dana_pribadi', 'dana_lain'];

    /**
     * @return array<string, string> kunci SubmissionFormV1::FIELDS => nilai
     */
    public static function of(LegacyRow $submission, ?string $focus, ?string $trlCategory, ?string $proposalPath): array
    {
        $values = ['tkt' => $trlCategory, 'fokus' => $focus, 'proposal' => $proposalPath];
        foreach (self::TEXT as $key => $column) {
            $values[$key] = $submission->nullableString($column);
        }
        foreach (self::MONEY as $key => $column) {
            $values[$key] = self::rupiah($submission->nullableString($column));
        }

        $answers = [];
        foreach ($values as $key => $value) {
            $text = trim($value ?? '');
            if ($text === '' || ($text === '0' && in_array($key, self::ZERO_IS_BLANK, true))) {
                continue;
            }
            $answers[$key] = $text;
        }

        return $answers;
    }

    /**
     * Kategori TKT v1: "<nama> (TKT <tingkat>)", atau hanya nama bila tingkatnya "-" (keputusan builder 4).
     */
    public static function category(string $name, ?string $level): string
    {
        $level = trim($level ?? '');

        return $level === '' || $level === '-' ? trim($name) : trim($name)." (TKT {$level})";
    }

    /**
     * Kolom dana yang terisi tetapi bukan rupiah bulat: tidak menjadi isian, dilaporkan pemanggil.
     *
     * @return list<string>
     */
    public static function invalidMoney(LegacyRow $submission): array
    {
        return array_values(array_filter(self::MONEY, static function (string $column) use ($submission): bool {
            $text = trim($submission->nullableString($column) ?? '');

            return $text !== '' && self::rupiah($text) === null;
        }));
    }

    private static function rupiah(?string $value): ?string
    {
        $text = trim($value ?? '');
        if ($text === '') {
            return null;
        }
        try {
            return (string) Rupiah::parse($text);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
