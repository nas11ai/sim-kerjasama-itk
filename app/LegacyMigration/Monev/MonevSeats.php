<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateMonevScores;

/**
 * Satu kursi reviewer per baris submission_monevs pada laporan anaknya; (laporan, reviewer v2) ganda digabung, yang
 * menang diubah paling akhir lalu id terkecil. Baris tanpa laporan sudah dilaporkan langkah laporan-monev.
 */
final class MonevSeats
{
    /**
     * @param  list<LegacyRow>  $rows  sesudah berkas aturan, urut id
     * @return list<array{winner: LegacyRow, losers: list<int>, report: int, reviewer: int}>
     */
    public static function group(array $rows, MigrationContext $context): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $report = $context->ids->find('submission_monevs', $row->id(), 'form_submissions');
            if ($report === null) {
                continue;
            }
            $reviewer = $context->ids->find('reviewers', $row->nullableInt('reviewer_id') ?? 0, 'reviewers');
            if ($reviewer === null) {
                $context->report->add(new Finding(MigrateMonevScores::NAME, FindingCode::OrphanReference, 'submission_monevs', $row->id(), 'reviewer tidak dimigrasikan, baris dilewati'));

                continue;
            }
            $groups["{$report}:{$reviewer}"][] = ['row' => $row, 'report' => $report, 'reviewer' => $reviewer];
        }

        $seats = [];
        foreach ($groups as $group) {
            usort($group, static fn (array $a, array $b): int => [self::stamp($b['row']), $a['row']->id()] <=> [self::stamp($a['row']), $b['row']->id()]);
            $losers = array_map(static fn (array $entry): int => $entry['row']->id(), array_slice($group, 1));
            foreach ($losers as $loser) {
                $context->report->add(new Finding(MigrateMonevScores::NAME, FindingCode::DuplicateRow, 'submission_monevs', $loser, "kursi orang yang sama digabung ke #{$group[0]['row']->id()}"));
            }
            $seats[] = ['winner' => $group[0]['row'], 'losers' => $losers, 'report' => $group[0]['report'], 'reviewer' => $group[0]['reviewer']];
        }

        return $seats;
    }

    private static function stamp(LegacyRow $row): string
    {
        return $row->nullableString('updated_at') ?? $row->nullableString('created_at') ?? '';
    }
}
