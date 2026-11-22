<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\TargetNotEmpty;
use App\LegacyMigration\Exceptions\UnknownStep;
use App\LegacyMigration\Report\MigrationReport;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menjalankan langkah berurutan, masing-masing dalam satu transaksi dan tanpa
 * event model Eloquent (desain §6.1; batasnya di ADR 0020 keputusan 2).
 *
 * Satu aturan kegagalan: apa pun yang gagal sebelum langkah pertama (berkas
 * aturan, --until, target tidak kosong, tabel target belum dimigrasi) dicatat
 * sebagai langkah 'persiapan'; langkah yang gagal di-rollback dan dicatat
 * dengan namanya. Keduanya lalu dilempar ulang. Jalan itu berakhir di sana:
 * buang MigrationContext-nya (cache IdMap bisa memuat pemetaan yang sudah
 * di-rollback), jangan dipakai ulang.
 */
final class MigrationRunner
{
    public const PREPARATION = 'persiapan';

    /**
     * Pekerjaan sebelum langkah pertama, misalnya memuat berkas aturan.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function prepare(MigrationReport $report, Closure $work): mixed
    {
        try {
            return $work();
        } catch (Throwable $e) {
            $report->fail(self::PREPARATION, FailureDescription::of($e));

            throw $e;
        }
    }

    /**
     * @param  list<Step>  $steps
     */
    public function run(array $steps, MigrationContext $context, ?string $until = null): MigrationReport
    {
        $this->prepare($context->report, function () use ($steps, $until): void {
            $this->guardKnownStep($steps, $until);
            $this->guardEmptyTarget();
        });

        foreach ($steps as $step) {
            $this->runStep($step, $context);

            if ($step->name() === $until) {
                break;
            }
        }

        return $context->report;
    }

    /**
     * @param  list<Step>  $steps
     */
    private function guardKnownStep(array $steps, ?string $until): void
    {
        if ($until === null || in_array($until, array_map(static fn (Step $step): string => $step->name(), $steps), true)) {
            return;
        }

        throw UnknownStep::named($until);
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
