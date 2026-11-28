<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Rupiah;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Baris RAB v1 menjadi budget_line_items apa adanya (volume 0 ikut; total_dana tidak dicocokkan). Total yang tidak sama
 * dengan volume x harga dilaporkan tetapi barisnya tetap masuk. Lampiran RAB v1 belum punya padanan v2: hanya diarsip
 * dan dilaporkan. budget_plan_components sudah diarsip MIG-2.
 */
final class MigrateBudgetLines implements Step
{
    public const NAME = 'rab';

    private const BATCH = 500;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        [$total, $written] = [0, 0];
        foreach ($context->source->table('submission_budget_plans')->orderBy('id')->get()->chunk(self::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of('submission_budget_plans', $raw), $chunk->all());
            $rows = array_values(array_filter(array_map(fn (LegacyRow $original): ?array => $this->row($context, $submissions, $original), $originals)));
            $rows === [] || DB::table('budget_line_items')->insert($rows);
            $context->archive->archive('submission_budget_plans', $originals);
            $total += count($originals);
            $written += count($rows);
        }
        $context->report->count(new RowCount(self::NAME, 'submission_budget_plans', $total, 'budget_line_items', $written));
        $this->archiveAttachments($context);
    }

    /**
     * @return array{form_submission_id: int, budget_component_id: int, item_name: string, unit: string, volume: int, unit_price: int, total: int, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}|null
     */
    private function row(MigrationContext $context, MigratedSubmissions $submissions, LegacyRow $source): ?array
    {
        if (RuleSkip::applies($context, self::NAME, $source)) {
            return null;
        }
        $row = $context->rules->apply($source);
        $submission = $submissions->find($row->int('submission_id'));
        $component = $context->ids->find('budget_plan_components', $row->int('budget_plan_component_id'), 'budget_components');
        if ($submission === null || $component === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submission_budget_plans', $row->id(), 'pengajuan atau komponen RAB tidak dimigrasikan, baris dilewati'));

            return null;
        }
        try {
            $price = Rupiah::parse($row->string('harga_satuan'));
            $line = Rupiah::parse($row->string('total'));
        } catch (InvalidArgumentException $e) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submission_budget_plans', $row->id(), 'harga_satuan atau total bukan rupiah bulat: '.$e->getMessage()));

            return null;
        }
        $volume = $row->int('volume');
        // BR-BUD-04 tidak diterapkan di sini: RAB v1 dipindah apa adanya, selisih hanya dilaporkan.
        if ($line !== $volume * $price) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submission_budget_plans', $row->id(), 'total tidak sama dengan volume x harga'));
        }

        return [
            'form_submission_id' => $submission, 'budget_component_id' => $component, 'item_name' => trim($row->string('item')),
            'unit' => trim($row->string('satuan')), 'volume' => $volume, 'unit_price' => $price, 'total' => $line,
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    private function archiveAttachments(MigrationContext $context): void
    {
        foreach (['budget_plan_outer_types', 'budget_plan_outers'] as $table) {
            $originals = [];
            foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
                $originals[] = LegacyRow::of($table, $raw);
            }
            $context->archive->archive($table, $originals);
            if ($table === 'budget_plan_outers') {
                foreach ($originals as $original) {
                    $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, $table, $original->id(), 'lampiran RAB v1 belum dipetakan'));
                }
            }
        }
    }
}
