<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Reviews\ParentSubmissions;
use App\LegacyMigration\Reviews\RoundFacts;
use App\LegacyMigration\Reviews\RoundPlan;
use App\LegacyMigration\Reviews\RoundWriter;
use App\LegacyMigration\Step;
use App\States\Submission\Resubmitted;

/**
 * Putaran review untuk pengajuan induk hasil migrasi yang punya kursi, diturunkan dari keadaan v2 yang sudah ditulis
 * langkah review dan revisi (keputusan builder 1 dan 10). Laporan monev tidak berputaran. Tidak membaca sumber v1.
 */
final class MigrateReviewRounds implements Step
{
    public const NAME = 'putaran';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $facts = RoundFacts::load();
        $writer = new RoundWriter($facts);
        [$submissions, $rounds] = [0, 0];
        foreach (ParentSubmissions::load()->all() as $id => $parent) {
            if ($facts->seats($id) === []) {
                continue;
            }
            $submissions++;
            $plan = RoundPlan::for($parent['status'], $this->hasNotes($facts, $id, $parent['status']));
            if ($plan === []) {
                $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submissions', $parent['legacy'], "pengajuan {$parent['status']} dengan reviewer, putaran tidak ditulis"));

                continue;
            }
            $rounds += $writer->write($id, $plan, $parent['updated']);
        }

        $context->report->count(new RowCount(self::NAME, 'submissions', $submissions, 'review_rounds', $rounds));
    }

    /**
     * Pengajuan Dikirim Ulang diperiksa ulang hanya oleh pemegang catatan terbuka; tanpa catatan terbuka ia langsung siap.
     */
    private function hasNotes(RoundFacts $facts, int $submissionId, string $status): bool
    {
        $notes = $facts->notes($submissionId);
        if ($status !== Resubmitted::$name) {
            return $notes !== [];
        }

        return array_filter($notes, static fn (array $note): bool => $note['open']) !== [];
    }
}
