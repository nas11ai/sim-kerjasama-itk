<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menulis satu research_outputs lewat DB::table() (ADR 0020 butir 2), mencatat peta id, dan melaporkan kolom yang
 * dikosongkan atau diturunkan.
 */
final class OutputWriter
{
    public function __construct(private readonly MigrationContext $context) {}

    public function insert(LegacyRow $row, MappedOutput $out, int $submissionId, int $createdBy): int
    {
        $created = $row->utcDateTime('created_at') ?? $out->createdAt ?? $this->fromSubmission($row, $submissionId);
        $id = DB::table('research_outputs')->insertGetId([
            'form_submission_id' => $submissionId,
            'output_type' => $out->outputType,
            'metadata' => json_encode($out->metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_by' => $createdBy,
            'created_at' => $created,
            'updated_at' => $row->utcDateTime('updated_at') ?? $created,
        ]);
        $this->context->ids->record($row->table(), $row->id(), 'research_outputs', $id);
        $this->report($row, FindingCode::InvalidValue, $out->invalid, 'dikosongkan');
        $this->report($row, FindingCode::DerivedValue, $out->derived, 'tahun diambil dari teks');

        return $id;
    }

    private function fromSubmission(LegacyRow $row, int $submissionId): CarbonImmutable
    {
        $updated = DB::table('form_submissions')->where('id', $submissionId)->value('updated_at');
        $this->report($row, FindingCode::DerivedValue, ['created_at'], 'diambil dari pengajuan');

        return CarbonImmutable::parse(is_string($updated) ? $updated : 'now');
    }

    /**
     * @param  list<string>  $columns
     */
    private function report(LegacyRow $row, FindingCode $code, array $columns, string $what): void
    {
        foreach ($columns as $column) {
            $this->context->report->add(new Finding(MigrateResearchOutputs::NAME, $code, $row->table(), $row->id(), "{$column}: {$what}"));
        }
    }
}
