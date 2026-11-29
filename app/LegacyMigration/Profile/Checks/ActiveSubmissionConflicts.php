<?php

namespace App\LegacyMigration\Profile\Checks;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Profile\ProfileCheck;
use App\LegacyMigration\Profile\ProfileRows;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

/**
 * BR-SM-01: satu profil hanya boleh punya satu pengajuan aktif (terkirim dan
 * tidak Ditolak) per periode dan skema.
 */
final class ActiveSubmissionConflicts implements ProfileCheck
{
    private const REJECTED = 3;

    public function run(LegacySource $source, MigrationReport $report): void
    {
        $groups = [];
        $rows = $source->table('submissions')
            ->select('id', 'user_profile_id', 'submission_period_id', 'scheme_id', 'is_submitted', 'submission_status_id')
            ->orderBy('id')
            ->get();

        ProfileRows::each($report, 'submissions', $rows, function (LegacyRow $submission) use (&$groups): void {
            if (!$submission->bool('is_submitted') || $submission->nullableInt('submission_status_id') === self::REJECTED) {
                return;
            }
            // Periode atau skema NULL tidak pernah dianggap duplikat: semantik
            // unique index PostgreSQL, dan BR-SM-01 mengizinkannya.
            if ($submission->nullableInt('submission_period_id') === null || $submission->nullableInt('scheme_id') === null) {
                return;
            }
            $key = self::groupKey($submission);
            $groups[$key][] = $submission->id();
        });

        foreach ($groups as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            foreach ($ids as $id) {
                $report->add(new Finding(DataProfiler::STEP, FindingCode::ActiveSubmissionConflict, 'submissions', $id, 'grup '.count($ids).' pengajuan'));
            }
        }
    }

    /** Profil, periode, dan skema: satu kunci = satu kesempatan pengajuan aktif. */
    private static function groupKey(LegacyRow $submission): string
    {
        return implode('|', [
            $submission->nullableInt('user_profile_id') ?? 'null',
            $submission->nullableInt('submission_period_id') ?? 'null',
            $submission->nullableInt('scheme_id') ?? 'null',
        ]);
    }
}
