<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\Exceptions\MissingSubmissionTime;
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

    public function insert(LegacyRow $row, MappedOutput $out, SubmissionOwner $owner): int
    {
        $created = $this->createdAt($row, $out, $owner);
        $id = DB::table('research_outputs')->insertGetId([
            'form_submission_id' => $owner->submissionId,
            'output_type' => $out->outputType,
            'metadata' => json_encode($out->metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_by' => $owner->createdBy,
            'created_at' => $created,
            'updated_at' => $row->utcDateTime('updated_at') ?? $created,
        ]);
        $this->context->ids->record($row->table(), $row->id(), 'research_outputs', $id);
        foreach ($out->invalid as $column => $why) {
            $this->context->report->add(new Finding(MigrateResearchOutputs::NAME, FindingCode::InvalidValue, $row->table(), $row->id(), "{$column}: {$why}", column: $column));
        }
        $this->report($row, FindingCode::DerivedValue, $out->derived, 'tahun diambil dari teks');

        return $id;
    }

    /**
     * Waktu v1 sendiri, lalu file anak tertua, lalu waktu ubah pengajuan v2; tanpa ketiganya tidak ada yang ditebak.
     */
    private function createdAt(LegacyRow $row, MappedOutput $out, SubmissionOwner $owner): CarbonImmutable
    {
        $own = $row->utcDateTime('created_at');
        if ($own !== null) {
            return $own;
        }
        if ($out->createdAt !== null) {
            $this->report($row, FindingCode::DerivedValue, ['created_at'], 'diambil dari file tertua');

            return $out->createdAt;
        }
        $this->report($row, FindingCode::DerivedValue, ['created_at'], 'diambil dari pengajuan');

        return $owner->updatedAt ?? throw MissingSubmissionTime::for($row->table(), $row->id());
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
