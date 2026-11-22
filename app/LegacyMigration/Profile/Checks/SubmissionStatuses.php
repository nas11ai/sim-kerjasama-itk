<?php

namespace App\LegacyMigration\Profile\Checks;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Profile\ProfileCheck;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

/**
 * Status v1 yang sah hanya 1..5 dan harus ada di submission_statuses.
 */
final class SubmissionStatuses implements ProfileCheck
{
    public function run(LegacySource $source, MigrationReport $report): void
    {
        $known = [];
        foreach ($source->table('submission_statuses')->select('id')->get() as $row) {
            $known[LegacyRow::of('submission_statuses', $row)->id()] = true;
        }

        foreach ($source->table('submissions')->select('id', 'submission_status_id')->orderBy('id')->get() as $row) {
            $submission = LegacyRow::of('submissions', $row);
            $status = $submission->nullableInt('submission_status_id');
            if ($status !== null && $status >= 1 && $status <= 5 && isset($known[$status])) {
                continue;
            }
            $report->add(new Finding(DataProfiler::STEP, FindingCode::UnknownStatus, 'submissions', $submission->id(), 'submission_status_id di luar 1..5 atau tidak ada di submission_statuses'));
        }
    }
}
