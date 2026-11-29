<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateBudgetLines;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;

/**
 * Desain §6.7 — per periode v1, jumlah total_dana dan jumlah RAB v1 sama dengan v2. Detail hanya nama kolom dan
 * selisihnya (v1 dikurangi v2), tidak pernah nilai satu pengajuan.
 */
final class FundsPerPeriod implements VerifyCheck
{
    public const NAME = 'rekonsiliasi-dana';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $sums = FundsSums::load($c, MigratedParents::load());
        // Baris RAB yang dilewati langkah rab tidak pernah ditulis; total yang bukan rupiah bulat sudah dihitung nol.
        $skipped = $c->migrate->findingIds(MigrateBudgetLines::NAME, 'submission_budget_plans', [FindingCode::OrphanReference, FindingCode::SkippedByRule]);

        $this->compare($c, 'total_dana', $sums->v1Funds(), $sums->v2Funds());
        $this->compare($c, 'submission_budget_plans.total', $sums->v1Budget($skipped), $sums->v2Budget());
    }

    /**
     * @param  array<int, int>  $v1  id periode v1 => jumlah
     * @param  array<int, int>  $v2  id periode v1 => jumlah
     */
    private function compare(VerifyContext $c, string $column, array $v1, array $v2): void
    {
        $periods = array_keys($v1 + $v2);
        sort($periods);
        foreach ($periods as $period) {
            $difference = ($v1[$period] ?? 0) - ($v2[$period] ?? 0);
            if ($difference !== 0) {
                $c->report->add(new Finding(self::NAME, FindingCode::UnexplainedDifference, 'submission_periods', $period, "{$column}: v1 dikurangi v2 = {$difference}"));
            }
        }
    }
}
