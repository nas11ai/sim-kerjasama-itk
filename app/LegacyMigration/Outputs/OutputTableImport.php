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

/**
 * Memindahkan satu tabel luaran v1: baca per kelompok, arsipkan sekali, tulis luaran dan filenya, lalu hitung baris.
 * File berasal dari kolom tabel itu sendiri atau dari tabel anak (HasChildFiles).
 */
final class OutputTableImport
{
    private int $written = 0;

    private int $files = 0;

    private int $attached = 0;

    /** @var array<int, list<LegacyRow>> id luaran v1 => file anaknya */
    private array $children = [];

    /** @var array<int, true> id luaran v1 yang sudah ditulis */
    private array $migrated = [];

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
        $mapper = $this->mapper;
        if ($mapper instanceof HasChildFiles) {
            $this->children = ChildFiles::load($this->context, MigrateResearchOutputs::NAME, $mapper->fileTable(), $mapper->fileParentColumn());
        }
        $total = 0;
        foreach ($this->context->source->table($table)->orderBy('id')->get()->chunk(ChunkedCopy::BATCH) as $chunk) {
            $originals = array_values(array_map(static fn (object $raw): LegacyRow => LegacyRow::of($table, $raw), $chunk->all()));
            $this->chunk($originals);
            $this->context->archive->archive($table, $originals);
            $total += count($originals);
        }
        $this->orphanFiles();
        $this->context->report->count(new RowCount(MigrateResearchOutputs::NAME, $table, $total, 'research_outputs', $this->written));
        $source = $this->fileSource();
        $source === null || $this->context->report->count(new RowCount(MigrateResearchOutputs::NAME, $source, $this->files, 'research_output_files', $this->attached));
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
        $owners = SubmissionOwner::load(array_column($resolved, 1));
        foreach ($resolved as [$row, $submission]) {
            $owner = $owners[$submission] ?? null;
            $owner === null ? $this->orphan($row, 'pengajuan tanpa pengusul, baris dilewati') : $this->import($row, $owner);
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

    private function import(LegacyRow $row, SubmissionOwner $owner): void
    {
        $files = $this->filesOf($row);
        $outputId = $this->writer->insert($row, $this->dated($row, $this->mapper->map($row), $files), $owner);
        $this->written++;
        $this->migrated[$row->id()] = true;
        $this->files += count($files);
        $column = $this->mapper->fileColumn() ?? ChildFiles::COLUMN;
        foreach ($files as $index => $file) {
            if ($this->outputFiles->attach($file, $column, $outputId, $index + 1)) {
                $this->attached++;
            }
        }
    }

    /**
     * @return list<LegacyRow> baris yang memuat path file luaran ini, urut id
     */
    private function filesOf(LegacyRow $row): array
    {
        if ($this->mapper instanceof HasChildFiles) {
            return $this->children[$row->id()] ?? [];
        }
        $column = $this->mapper->fileColumn();

        return $column === null || ($row->nullableString($column) ?? '') === '' ? [] : [$row];
    }

    /**
     * Luaran tanpa created_at v1 diberi waktu file anak tertuanya.
     *
     * @param  list<LegacyRow>  $files
     */
    private function dated(LegacyRow $row, MappedOutput $out, array $files): MappedOutput
    {
        if (!$this->mapper instanceof HasChildFiles || $row->utcDateTime('created_at') !== null) {
            return $out;
        }
        $times = array_filter(array_map(static fn (LegacyRow $file) => $file->utcDateTime('created_at'), $files));

        return $times === [] ? $out : $out->withCreatedAt(min($times));
    }

    /**
     * File anak yang luaran induknya tidak dipindah: dicatat, tidak disalin.
     */
    private function orphanFiles(): void
    {
        foreach ($this->children as $parent => $files) {
            if (isset($this->migrated[$parent])) {
                continue;
            }
            foreach ($files as $file) {
                $this->files++;
                $this->orphan($file, 'luaran induk tidak dimigrasikan, file dilewati');
            }
        }
    }

    /**
     * Sumber hitungan file (Ruling R1): kolom file tabel itu sendiri, atau tabel anaknya; null bila tidak ada file.
     */
    private function fileSource(): ?string
    {
        $mapper = $this->mapper;
        $column = $mapper->fileColumn();

        return $mapper instanceof HasChildFiles ? $mapper->fileTable() : ($column === null ? null : "{$mapper->table()}.{$column}");
    }

    private function orphan(LegacyRow $row, string $detail): void
    {
        $this->context->report->add(new Finding(MigrateResearchOutputs::NAME, FindingCode::OrphanReference, $row->table(), $row->id(), $detail));
    }
}
