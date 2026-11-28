<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use Illuminate\Support\Facades\DB;

/**
 * Memindahkan satu tabel luaran v1: baca per kelompok, arsipkan sekali, tulis luaran dan filenya, lalu hitung baris.
 */
final class OutputTableImport
{
    private int $written = 0;

    private int $files = 0;

    private int $attached = 0;

    private readonly OutputFiles $outputFiles;

    public function __construct(
        private readonly MigrationContext $context,
        private readonly OutputMapper $mapper,
        private readonly MigratedSubmissions $submissions,
        private readonly OutputWriter $writer,
    ) {
        $this->outputFiles = new OutputFiles($context, $mapper->fileLabel());
    }

    public function run(): void
    {
        $table = $this->mapper->table();
        $total = 0;
        foreach ($this->context->source->table($table)->orderBy('id')->get()->chunk(ChunkedCopy::BATCH) as $chunk) {
            $originals = array_values(array_map(static fn (object $raw): LegacyRow => LegacyRow::of($table, $raw), $chunk->all()));
            $this->chunk($originals);
            $this->context->archive->archive($table, $originals);
            $total += count($originals);
        }
        $this->context->report->count(new RowCount(MigrateResearchOutputs::NAME, $table, $total, 'research_outputs', $this->written));
        $column = $this->mapper->fileColumn();
        $column === null || $this->context->report->count(new RowCount(MigrateResearchOutputs::NAME, "{$table}.{$column}", $this->files, 'research_output_files', $this->attached));
    }

    /**
     * @param  list<LegacyRow>  $originals
     */
    private function chunk(array $originals): void
    {
        $resolved = [];
        foreach ($originals as $original) {
            $pair = $this->resolve($original);
            $pair === null || $resolved[] = $pair;
        }
        $owners = DB::table('form_submissions')->whereIn('id', array_column($resolved, 1))->pluck('submitted_by', 'id');
        foreach ($resolved as [$row, $submission]) {
            $owner = $owners[$submission] ?? null;
            $this->import($row, $submission, is_int($owner) ? $owner : null);
        }
    }

    /**
     * @return array{0: LegacyRow, 1: int}|null baris sesudah aturan dan id pengajuan v2-nya
     */
    private function resolve(LegacyRow $original): ?array
    {
        if (RuleSkip::applies($this->context, MigrateResearchOutputs::NAME, $original)) {
            return null;
        }
        $row = $this->context->rules->apply($original);
        $submission = $this->submissions->find($row->int('submission_id'));
        if ($submission === null) {
            $this->orphan($row, 'pengajuan tidak dimigrasikan, baris dilewati');

            return null;
        }

        return [$row, $submission];
    }

    private function import(LegacyRow $row, int $submission, ?int $owner): void
    {
        if ($owner === null) {
            $this->orphan($row, 'pengajuan tanpa pengusul, baris dilewati');

            return;
        }
        $outputId = $this->writer->insert($row, $this->mapper->map($row), $submission, $owner);
        $this->written++;
        $column = $this->mapper->fileColumn();
        if ($column === null || ($row->nullableString($column) ?? '') === '') {
            return;
        }
        $this->files++;
        $this->outputFiles->attach($row, $column, $outputId, 1) && $this->attached++;
    }

    private function orphan(LegacyRow $row, string $detail): void
    {
        $this->context->report->add(new Finding(MigrateResearchOutputs::NAME, FindingCode::OrphanReference, $row->table(), $row->id(), $detail));
    }
}
