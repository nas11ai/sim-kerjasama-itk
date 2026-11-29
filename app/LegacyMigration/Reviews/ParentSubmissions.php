<?php

namespace App\LegacyMigration\Reviews;

use App\LegacyMigration\LegacyRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan induk hasil migrasi (ber-legacy_id) seperti yang sudah tertulis di v2, dibaca sekali per langkah MIG-4.
 */
final class ParentSubmissions
{
    /**
     * @param  array<int, array{status: string, period: ?int, step: ?int, created: CarbonImmutable, updated: CarbonImmutable, user: int, legacy: int}>  $rows  id v2 =>
     */
    private function __construct(private readonly array $rows) {}

    public static function load(): self
    {
        $rows = [];
        $columns = ['id', 'legacy_id', 'status', 'submission_period_id', 'form_phase_detail_id', 'created_at', 'updated_at', 'submitted_by'];
        foreach (DB::table('form_submissions')->whereNotNull('legacy_id')->whereNull('parent_submission_id')->get($columns) as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $created = CarbonImmutable::parse($row->string('created_at'));
            $rows[$row->id()] = [
                'status' => $row->string('status'), 'period' => $row->nullableInt('submission_period_id'), 'step' => $row->nullableInt('form_phase_detail_id'),
                'created' => $created, 'updated' => CarbonImmutable::parse($row->nullableString('updated_at') ?? $row->string('created_at')), 'user' => $row->int('submitted_by'), 'legacy' => $row->int('legacy_id'),
            ];
        }

        return new self($rows);
    }

    /**
     * @return array{status: string, period: ?int, step: ?int, created: CarbonImmutable, updated: CarbonImmutable, user: int, legacy: int}|null
     */
    public function find(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    /**
     * @return array<int, array{status: string, period: ?int, step: ?int, created: CarbonImmutable, updated: CarbonImmutable, user: int, legacy: int}>
     */
    public function all(): array
    {
        return $this->rows;
    }
}
