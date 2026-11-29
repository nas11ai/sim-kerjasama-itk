<?php

namespace App\LegacyMigration\Reviews;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateReviews;
use Carbon\CarbonImmutable;

/**
 * Kursi reviewer per (pengajuan v2, reviewer v2). Reviewer v1 per tahun sudah digabung per orang (MIG-2), jadi satu
 * orang bisa punya beberapa baris di satu pengajuan; yang menang evaluasinya paling baru, lalu id terkecil
 * (keputusan builder 6).
 */
final class ReviewSeats
{
    /**
     * @param  list<LegacyRow>  $rows  baris reviewer_submission_revisions sesudah berkas aturan, urut id
     * @param  array<int, CarbonImmutable>  $lastEvaluationAt  id baris => waktu evaluasi terakhirnya
     * @return list<Seat>
     */
    public static function group(array $rows, array $lastEvaluationAt, MigrationContext $context): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $submission = $context->ids->find('submissions', $row->int('submission_id'), 'form_submissions');
            $reviewer = $context->ids->find('reviewers', $row->int('reviewer_id'), 'reviewers');
            if ($submission === null || $reviewer === null) {
                $context->report->add(new Finding(MigrateReviews::NAME, FindingCode::OrphanReference, $row->table(), $row->id(), 'pengajuan atau reviewer tidak dimigrasikan, baris dilewati'));

                continue;
            }
            $groups["{$submission}:{$reviewer}"][] = ['id' => $row->id(), 'submission' => $submission, 'reviewer' => $reviewer];
        }

        $seats = [];
        foreach ($groups as $group) {
            usort($group, static fn (array $a, array $b): int => [self::time($lastEvaluationAt, $b['id']), $a['id']] <=> [self::time($lastEvaluationAt, $a['id']), $b['id']]);
            $losers = array_column(array_slice($group, 1), 'id');
            sort($losers);
            foreach ($losers as $loser) {
                $context->report->add(new Finding(MigrateReviews::NAME, FindingCode::DuplicateRow, 'reviewer_submission_revisions', $loser, "kursi orang yang sama digabung ke #{$group[0]['id']}"));
            }
            $seats[] = new Seat($group[0]['id'], $losers, $group[0]['submission'], $group[0]['reviewer']);
        }

        return $seats;
    }

    /**
     * @param  array<int, CarbonImmutable>  $lastEvaluationAt
     */
    private static function time(array $lastEvaluationAt, int $id): int
    {
        return isset($lastEvaluationAt[$id]) ? $lastEvaluationAt[$id]->getTimestamp() : PHP_INT_MIN;
    }
}
