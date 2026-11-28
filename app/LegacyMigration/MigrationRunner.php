<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\DuplicateStepName;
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
 */
final class MigrationRunner
{
    /**
     * Satu aturan kegagalan: apa pun yang gagal sebelum langkah pertama (berkas aturan,
     * --until, target tidak kosong, tabel target belum dimigrasi) dicatat dengan nama ini.
     */
    public const PREPARATION = 'persiapan';

    /**
     * Membangun bahan jalan (berkas aturan, akar storage v1); kegagalannya dicatat sebagai persiapan.
     *
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public function prepare(MigrationReport $report, Closure $build)
    {
        try {
            return $build();
        } catch (Throwable $e) {
            throw $this->recorded($report, self::PREPARATION, $e);
        }
    }

    /**
     * @param  list<Step>  $steps
     */
    public function run(array $steps, MigrationContext $context, ?string $until = null): MigrationReport
    {
        try {
            $this->guardUniqueNames($steps);
            $this->guardKnownStep($steps, $until);
            $this->guardEmptyTarget();
        } catch (Throwable $e) {
            throw $this->recorded($context->report, self::PREPARATION, $e);
        }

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
    private function guardUniqueNames(array $steps): void
    {
        $seen = [];
        foreach ($steps as $step) {
            if (isset($seen[$step->name()])) {
                throw DuplicateStepName::named($step->name());
            }
            $seen[$step->name()] = true;
        }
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
        foreach (['legacy_id_maps', 'legacy_files', 'form_submissions'] as $table) {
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
            throw $this->recorded($context->report, $step->name(), $e);
        }
    }

    /**
     * Langkah yang gagal sudah di-rollback dan dicatat dengan namanya; exception-nya
     * dilempar ulang pemanggil. Jalan berakhir di sana (lihat MigrationContext).
     */
    private function recorded(MigrationReport $report, string $step, Throwable $e): Throwable
    {
        $report->fail($step, FailureDescription::of($e));

        return $e;
    }
}
