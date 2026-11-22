<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\TargetNotEmpty;
use App\LegacyMigration\Exceptions\UnknownStep;
use App\LegacyMigration\Report\MigrationReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menjalankan langkah berurutan, masing-masing dalam satu transaksi dan tanpa
 * event model (desain §6.1: tidak ada observer, audit, atau notifikasi).
 *
 * Langkah yang gagal di-rollback, dicatat di laporan, lalu exception dilempar
 * ulang. Jalan itu berakhir di sana: buang MigrationContext-nya (cache IdMap
 * bisa memuat pemetaan yang sudah di-rollback), jangan dipakai ulang.
 */
final class MigrationRunner
{
    /**
     * @param  list<Step>  $steps
     */
    public function run(array $steps, MigrationContext $context, ?string $until = null): MigrationReport
    {
        if ($until !== null && !in_array($until, array_map(static fn (Step $step): string => $step->name(), $steps), true)) {
            throw UnknownStep::named($until);
        }

        try {
            $this->guardEmptyTarget();
        } catch (TargetNotEmpty $e) {
            $context->report->fail('target', FailureDescription::of($e));

            throw $e;
        }

        foreach ($steps as $step) {
            $this->runStep($step, $context);

            if ($step->name() === $until) {
                break;
            }
        }

        return $context->report;
    }

    private function guardEmptyTarget(): void
    {
        foreach (['legacy_id_maps', 'form_submissions'] as $table) {
            if (DB::table($table)->exists()) {
                throw TargetNotEmpty::because($table);
            }
        }
    }

    private function runStep(Step $step, MigrationContext $context): void
    {
        try {
            Model::withoutEvents(static fn () => DB::transaction(static fn () => $step->run($context)));
        } catch (Throwable $e) {
            $context->report->fail($step->name(), FailureDescription::of($e));

            throw $e;
        }
    }
}
