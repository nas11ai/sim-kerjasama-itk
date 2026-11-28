<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Step;
use Illuminate\Support\Facades\DB;

/**
 * Komponen RAB v1 dipetakan ke budget_components menurut nama; yang belum ada dibuat.
 * Seeder v2 memang memakai nama lain, jadi pembuatan di sini bukan temuan.
 */
final class MigrateBudgetComponents implements Step
{
    public const NAME = 'komponen-rab';

    private const SOURCE = 'budget_plan_components';

    private const TARGET = 'budget_components';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $sourceRows = [];
        $mapped = 0;

        foreach ($context->source->table(self::SOURCE)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of(self::SOURCE, $raw);
            $sourceRows[] = $original;

            $reason = $context->rules->skipReason(self::SOURCE, $original->id());
            if ($reason !== null) {
                $context->report->add(new Finding(self::NAME, FindingCode::SkippedByRule, self::SOURCE, $original->id(), $reason));

                continue;
            }

            $row = $context->rules->apply($original);
            $name = trim($row->string('nama'));

            $componentId = $this->findByName($name) ?? DB::table(self::TARGET)->insertGetId([
                'name' => $name,
                'is_active' => $row->bool('is_active'),
                'created_at' => $row->utcDateTime('created_at'),
                'updated_at' => $row->utcDateTime('updated_at'),
            ]);

            $context->ids->record(self::SOURCE, $row->id(), self::TARGET, $componentId);
            $mapped++;
        }

        $context->archive->archive(self::SOURCE, $sourceRows);
        $context->report->count(new RowCount(self::NAME, self::SOURCE, count($sourceRows), self::TARGET, $mapped));
    }

    private function findByName(string $name): ?int
    {
        $row = DB::table(self::TARGET)->where('name', $name)->orderBy('id')->first(['id']);

        return $row === null ? null : LegacyRow::of(self::TARGET, $row)->id();
    }
}
