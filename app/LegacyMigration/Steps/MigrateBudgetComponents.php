<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\NameMatchedReferences;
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
        (new NameMatchedReferences($context, self::NAME))->map(
            self::SOURCE,
            self::TARGET,
            fn (string $name): ?int => $this->findByName($name),
            static fn (string $name, LegacyRow $row): int => DB::table(self::TARGET)->insertGetId([
                'name' => $name,
                'is_active' => $row->bool('is_active'),
                'created_at' => $row->utcDateTime('created_at'),
                'updated_at' => $row->utcDateTime('updated_at'),
            ]),
        );
    }

    private function findByName(string $name): ?int
    {
        $row = DB::table(self::TARGET)->where('name', $name)->orderBy('id')->first(['id']);

        return $row === null ? null : LegacyRow::of(self::TARGET, $row)->id();
    }
}
