<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\NameMatchedReferences;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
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
        $this->retireUnusedSeeded($context);
    }

    /**
     * Keputusan pemilik P3: set v1 dipakai pengajuan lama, jadi komponen seeder yang tidak dipakai v1 dinonaktifkan
     * (bukan dihapus) supaya peneliti tidak melihat dua set. Hanya bila v1 punya komponen aktif.
     */
    private function retireUnusedSeeded(MigrationContext $context): void
    {
        if (!$this->v1HasActiveComponent($context)) {
            return;
        }

        $used = DB::table('legacy_id_maps')->where('source_table', self::SOURCE)->where('target_table', self::TARGET)->pluck('target_id');

        $retired = DB::table(self::TARGET)->whereNotIn('id', $used)->where('is_active', true)->orderBy('name')->pluck('name', 'id');
        if ($retired->isEmpty()) {
            return;
        }

        DB::table(self::TARGET)->whereIn('id', $retired->keys())->update(['is_active' => false, 'updated_at' => now()]);
        $context->report->add(new Finding(self::NAME, FindingCode::RetiredReference, self::TARGET, null,
            "{$retired->count()} komponen bawaan seeder yang tidak dipakai v1 dinonaktifkan: ".$retired->implode(', ')));
    }

    private function v1HasActiveComponent(MigrationContext $context): bool
    {
        foreach ($context->source->table(self::SOURCE)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of(self::SOURCE, $raw);
            if ($context->rules->skipReason(self::SOURCE, $original->id()) === null && $context->rules->apply($original)->bool('is_active')) {
                return true;
            }
        }

        return false;
    }

    private function findByName(string $name): ?int
    {
        $row = DB::table(self::TARGET)->where('name', $name)->orderBy('id')->first(['id']);

        return $row === null ? null : LegacyRow::of(self::TARGET, $row)->id();
    }
}
