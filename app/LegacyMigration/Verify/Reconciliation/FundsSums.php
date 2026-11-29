<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Rupiah;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Jumlah dana per periode v1 di kedua sisi, hanya atas pengajuan v1 yang ber-legacy_id di v2. Semua jumlah
 * dikelompokkan per id periode v1: sisi v1 menurut kolom periodenya, sisi v2 menurut MigratedParents.
 */
final readonly class FundsSums
{
    /**
     * @param  array<int, array{period: int, type: int, total: int}>  $submissions  id pengajuan v1 => periode, jenis, total_dana
     * @param  array<int, array{id: int, period: int, status: string}>  $parents
     */
    private function __construct(
        private VerifyContext $c,
        private array $submissions,
        private array $parents,
    ) {}

    /**
     * @param  array<int, array{id: int, period: int, status: string}>  $parents
     */
    public static function load(VerifyContext $c, array $parents): self
    {
        $submissions = [];
        // B37 — sisi v1 sesudah `fix` berkas aturan, sama dengan langkah pengajuan dan rab; baris dibaca utuh karena
        // `from` boleh menunjuk kolom mana pun.
        foreach ($c->source->table('submissions')->orderBy('id')->get() as $raw) {
            $row = $c->rules->apply(LegacyRow::of('submissions', $raw));
            if (!isset($parents[$row->id()])) {
                continue;
            }
            $submissions[$row->id()] = [
                'period' => $row->nullableInt('submission_period_id') ?? 0, 'type' => $row->nullableInt('submission_type_id') ?? 0,
                'total' => self::rupiah($row->nullableString('total_dana')) ?? 0,
            ];
        }

        return new self($c, $submissions, $parents);
    }

    /**
     * @return array<int, int> id periode v1 => jumlah total_dana v1
     */
    public function v1Funds(): array
    {
        $sums = [];
        foreach ($this->submissions as $submission) {
            $sums[$submission['period']] = ($sums[$submission['period']] ?? 0) + $submission['total'];
        }

        return $sums;
    }

    /**
     * @return array<int, int> id periode v1 => jumlah isian total_dana v2
     */
    public function v2Funds(): array
    {
        $fields = [];
        foreach (array_unique(array_column($this->submissions, 'type')) as $type) {
            $fields[] = FormV1Structure::forType($type)->fieldIds['total_dana'] ?? 0;
        }
        $rows = DB::table('form_field_responses')
            ->join('form_submissions', 'form_submissions.id', '=', 'form_field_responses.form_submission_id')
            ->whereNotNull('form_submissions.legacy_id')->whereIn('form_field_responses.form_field_id', $fields)
            ->get(['form_submissions.legacy_id as legacy_id', 'form_field_responses.value as value']);

        return $this->v2Sums($rows->all(), static fn (LegacyRow $row): int => self::rupiah($row->nullableString('value')) ?? 0);
    }

    /**
     * @param  array<int, true>  $skipped  baris RAB v1 yang dilewati langkah rab dengan temuan
     * @return array<int, int> id periode v1 => jumlah submission_budget_plans.total
     */
    public function v1Budget(array $skipped): array
    {
        $sums = [];
        foreach ($this->c->source->table('submission_budget_plans')->orderBy('id')->get() as $raw) {
            $line = $this->c->rules->apply(LegacyRow::of('submission_budget_plans', $raw));
            $submission = $this->submissions[$line->nullableInt('submission_id') ?? 0] ?? null;
            $total = isset($skipped[$line->id()]) ? null : self::lineTotal($line);
            if ($submission === null || $total === null) {
                continue;
            }
            $sums[$submission['period']] = ($sums[$submission['period']] ?? 0) + $total;
        }

        return $sums;
    }

    /**
     * @return array<int, int> id periode v1 => jumlah budget_line_items.total
     */
    public function v2Budget(): array
    {
        $rows = DB::table('budget_line_items')
            ->join('form_submissions', 'form_submissions.id', '=', 'budget_line_items.form_submission_id')
            ->whereNotNull('form_submissions.legacy_id')->whereNull('budget_line_items.deleted_at')
            ->get(['form_submissions.legacy_id as legacy_id', 'budget_line_items.total as total']);

        return $this->v2Sums($rows->all(), static fn (LegacyRow $row): int => $row->int('total'));
    }

    /**
     * @param  array<array-key, object>  $rows  baris ber-legacy_id
     * @param  callable(LegacyRow): int  $amount
     * @return array<int, int>
     */
    private function v2Sums(array $rows, callable $amount): array
    {
        $sums = [];
        foreach ($rows as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $period = $this->parents[$row->int('legacy_id')]['period'] ?? 0;
            $sums[$period] = ($sums[$period] ?? 0) + $amount($row);
        }

        return $sums;
    }

    /**
     * Langkah rab melewati baris yang harga_satuan atau total-nya bukan rupiah bulat (invalid_value).
     */
    private static function lineTotal(LegacyRow $line): ?int
    {
        return self::rupiah($line->nullableString('harga_satuan')) === null ? null : self::rupiah($line->nullableString('total'));
    }

    /**
     * Null untuk nilai yang bukan rupiah bulat: langkah pengajuan dan rab tidak menulisnya (temuan invalid_value).
     */
    private static function rupiah(?string $text): ?int
    {
        try {
            return Rupiah::parse(trim($text ?? ''));
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
