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
     * langkah ini) dan pengumuman post_files (Ruling R2: file hilang tidak memakai kode lewati; FileManifest).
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
        'pengumuman' => ['posts'],
        'aktivitas' => ['user_activity_logs'],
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

    public static function isOneToOne(string $step, string $sourceTable): bool
    {
        return in_array($sourceTable, self::ONE_TO_ONE[$step] ?? [], true);
    }
}
