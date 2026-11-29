<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\Report\FindingCode;

/**
 * Pasangan hitungan yang menulis paling banyak satu baris target per baris sumber, dan melaporkan setiap baris yang
 * dilewati dengan temuan di langkah dan tabel yang sama. Hanya untuk pasangan ini selisih bisa ditagih per baris.
 */
final class CountPairs
{
    /**
     * Dikeluarkan: penilaian-monev (submission_monevs tanpa laporan anak dilaporkan langkah laporan-monev, bukan
     * langkah ini).
     *
     * @var array<string, list<string>>
     */
    public const ONE_TO_ONE = [
        'pengguna' => ['users'],
        'pengajuan' => ['submissions'],
        'rab' => ['submission_budget_plans'],
        'target-luaran' => ['submission_outers'],
        'review' => ['reviewer_submission_revisions'],
        'revisi' => ['submission_revisions', 'revision_fixes'],
        'luaran' => ['publication_histories', 'articles', 'meeting_histories', 'books', 'pks', 'intellectual_properties', 'prototypes'],
        'pengumuman' => ['posts', 'post_files'],
        'aktivitas' => ['user_activity_logs'],
    ];

    /**
     * Pasangan yang mencatat setiap baris tertulis, dan hanya itu, di legacy_id_maps. Review tidak ikut karena kursi
     * gabungan dipetakan ke kursi yang dipertahankan.
     *
     * @var array<string, array<string, string>> langkah => tabel sumber => tabel target di legacy_id_maps
     */
    public const WRITTEN_MAPS = [
        'pengguna' => ['users' => 'users'],
        'pengajuan' => ['submissions' => 'form_submissions'],
        'rab' => ['submission_budget_plans' => 'budget_line_items'],
        'revisi' => ['submission_revisions' => 'review_summaries', 'revision_fixes' => 'review_comments'],
        'luaran' => [
            'publication_histories' => 'research_outputs', 'articles' => 'research_outputs', 'meeting_histories' => 'research_outputs',
            'books' => 'research_outputs', 'pks' => 'research_outputs', 'intellectual_properties' => 'research_outputs', 'prototypes' => 'research_outputs',
        ],
        'pengumuman' => ['posts' => 'announcements'],
    ];

    /** @var list<FindingCode> kode temuan yang berarti baris sumbernya tidak ditulis */
    public const SKIP_CODES = [
        FindingCode::OrphanReference,
        FindingCode::SkippedByRule,
        FindingCode::InvalidValue,
        FindingCode::UnknownStatus,
        FindingCode::DuplicateRow,
        FindingCode::UnsentDraft,
        FindingCode::EmptyRow,
        FindingCode::InactiveRow,
    ];

    /** Langkah tanpa peta id yang melewati baris dengan invalid_value (jenis luaran tidak dikenal). */
    private const INVALID_VALUE_SKIPS = ['target-luaran'];

    /** @var list<FindingCode> lampiran yang filenya tidak tersalin tidak membuat baris (keputusan builder MIG-5 butir 8) */
    private const POST_FILE_SKIP_CODES = [
        FindingCode::OrphanReference,
        FindingCode::SkippedByRule,
        FindingCode::InactiveRow,
        FindingCode::MissingFile,
        FindingCode::RejectedFile,
    ];

    public static function isOneToOne(string $step, string $sourceTable): bool
    {
        return in_array($sourceTable, self::ONE_TO_ONE[$step] ?? [], true);
    }

    /**
     * Tabel target di legacy_id_maps bila pasangan ini memetakan setiap baris tertulis, selain itu null.
     */
    public static function writtenMap(string $step, string $sourceTable): ?string
    {
        return self::WRITTEN_MAPS[$step][$sourceTable] ?? null;
    }

    /**
     * Tanpa peta id, invalid_value hanya dihitung di langkah yang melewati baris dengannya; di langkah lain baris
     * bertemuan itu tetap ditulis.
     *
     * @return list<FindingCode>
     */
    public static function skipCodes(string $step, string $sourceTable): array
    {
        if ($step === 'pengumuman' && $sourceTable === 'post_files') {
            return self::POST_FILE_SKIP_CODES;
        }
        if (self::writtenMap($step, $sourceTable) !== null || in_array($step, self::INVALID_VALUE_SKIPS, true)) {
            return self::SKIP_CODES;
        }

        return array_values(array_filter(self::SKIP_CODES, static fn (FindingCode $code): bool => $code !== FindingCode::InvalidValue));
    }
}
