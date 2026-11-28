<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Pengajuan v1 yang sudah dievaluasi reviewer (desain §6.4). Hanya dibaca: tabel reviewnya diarsip MIG-4.
 */
final class EvaluatedSubmissions
{
    /**
     * @return array<int, true> id pengajuan v1
     */
    public static function ids(MigrationContext $context): array
    {
        $revisions = [];
        foreach ($context->source->table('submission_evaluations')->get(['id', 'reviewer_submission_revision_id']) as $raw) {
            $id = LegacyRow::of('submission_evaluations', $raw)->nullableInt('reviewer_submission_revision_id');
            if ($id !== null) {
                $revisions[$id] = true;
            }
        }

        $submissions = [];
        foreach ($context->source->table('reviewer_submission_revisions')->get(['id', 'submission_id']) as $raw) {
            $row = LegacyRow::of('reviewer_submission_revisions', $raw);
            $submissionId = $row->nullableInt('submission_id');
            if ($submissionId !== null && isset($revisions[$row->id()])) {
                $submissions[$submissionId] = true;
            }
        }

        return $submissions;
    }
}
