<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Activity\ActivityRow;
use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Permintaan v1 yang mengubah data masuk ke log audit v2. Tabel sumber (190 ribu baris, payload longtext) dibaca per
 * kelompok tanpa kolom payload dan tidak diarsip ke legacy_records: isinya sudah ada di activity_log (keputusan builder
 * MIG-5 butir 1 dan 2).
 */
final class MigrateActivityLogs implements Step
{
    public const NAME = 'aktivitas';

    public const TABLE = 'user_activity_logs';

    public const METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private const PAGE_VIEWS = ['GET', 'HEAD'];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $batch = [];
        $written = 0;
        $rows = $this->methods($context, self::METHODS)
            ->select(['id', 'user_id', 'url', 'method', 'created_at', 'updated_at'])
            ->lazyById(ChunkedCopy::BATCH);
        foreach ($rows as $raw) {
            $entry = $this->entry($context, LegacyRow::of(self::TABLE, $raw));
            if ($entry === null) {
                continue;
            }
            $batch[] = $entry;
            if (count($batch) === ChunkedCopy::BATCH) {
                $written += $this->flush($batch);
                $batch = [];
            }
        }
        $written += $this->flush($batch);
        $this->report($context, $written);
    }

    /**
     * @return array<string, string|int|CarbonImmutable|null>|null
     */
    private function entry(MigrationContext $context, LegacyRow $original): ?array
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $row = $context->rules->apply($original);
        $userId = $row->nullableInt('user_id');
        $user = $userId === null ? null : $context->ids->find('users', $userId, 'users');
        if ($user === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, self::TABLE, $row->id(), 'pengguna tidak dimigrasikan, baris dilewati'));

            return null;
        }

        return ActivityRow::of($row, $user);
    }

    /**
     * @param  list<array<string, string|int|CarbonImmutable|null>>  $batch
     */
    private function flush(array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        DB::table('activity_log')->insert($batch);

        return count($batch);
    }

    private function report(MigrationContext $context, int $written): void
    {
        $total = $context->source->count(self::TABLE);
        $migratable = $this->methods($context, self::METHODS)->count();
        $pageViews = $this->methods($context, self::PAGE_VIEWS)->count();
        $others = $total - $migratable - $pageViews;
        $context->report->sourceRows(self::TABLE, $total);
        $context->report->count(new RowCount(self::NAME, self::TABLE, $migratable, 'activity_log', $written));
        if ($pageViews + $others === 0) {
            return;
        }
        $kind = $others === 0 ? 'GET/HEAD' : 'GET/HEAD dan method lain';
        $context->report->add(new Finding(self::NAME, FindingCode::NotMigrated, self::TABLE, null, ($pageViews + $others)." baris {$kind} (keputusan builder MIG-5 butir 1)"));
    }

    /**
     * @param  list<string>  $methods
     */
    private function methods(MigrationContext $context, array $methods): Builder
    {
        return $context->source->table(self::TABLE)
            ->whereRaw('UPPER(TRIM(method)) in ('.implode(',', array_fill(0, count($methods), '?')).')', $methods);
    }
}
