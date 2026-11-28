<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Rupiah;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Baris RAB v1 menjadi budget_line_items apa adanya (volume 0 ikut; total_dana tidak dicocokkan). Total yang tidak sama
 * dengan volume x harga dilaporkan tetapi barisnya tetap masuk. Lampiran RAB v1 belum punya padanan v2: hanya diarsip
 * dan dilaporkan. budget_plan_components sudah diarsip MIG-2.
 */
final class MigrateBudgetLines implements Step
{
    public const NAME = 'rab';

    private const COLUMN_LIMIT = 191;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        (new ChunkedCopy($context, self::NAME))->run('submission_budget_plans', 'budget_line_items', fn (LegacyRow $original): ?array => $this->row($context, $submissions, $original));
        $this->reportAttachments($context);
    }

    /**
     * @return array{form_submission_id: int, budget_component_id: int, item_name: string, unit: string, volume: int, unit_price: int, total: int, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}|null
     */
    private function row(MigrationContext $context, MigratedSubmissions $submissions, LegacyRow $original): ?array
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $row = $context->rules->apply($original);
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

        $item = trim($row->string('item'));
        $unit = trim($row->string('satuan'));
        if (mb_strlen($item) > self::COLUMN_LIMIT || mb_strlen($unit) > self::COLUMN_LIMIT) {
            // Teks panjang dipotong seukuran kolom v2; barisnya utuh di legacy_records.
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submission_budget_plans', $row->id(), 'item atau satuan dipotong ke '.self::COLUMN_LIMIT.' karakter'));
        }

        return [
            'form_submission_id' => $submission, 'budget_component_id' => $component, 'item_name' => mb_substr($item, 0, self::COLUMN_LIMIT),
            'unit' => mb_substr($unit, 0, self::COLUMN_LIMIT), 'volume' => $volume, 'unit_price' => $price, 'total' => $line,
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    private function reportAttachments(MigrationContext $context): void
    {
        ArchivedRows::read($context, 'budget_plan_outer_types');
        foreach (ArchivedRows::read($context, 'budget_plan_outers') as $outer) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'budget_plan_outers', $outer->id(), 'lampiran RAB v1 belum dipetakan'));
        }
    }
}
