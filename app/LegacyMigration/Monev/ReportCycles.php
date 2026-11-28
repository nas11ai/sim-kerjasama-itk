<?php

namespace App\LegacyMigration\Monev;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\FormsV1\MonevPercent;
use App\LegacyMigration\FormsV1\TypeUsage;
use App\LegacyMigration\FormsV1\V1Blueprint;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Reviews\ParentSubmissions;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Steps\MigrateMonevReports;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use App\States\Submission\Approved;

/**
 * Baris monev dan file tambahan v1 dikelompokkan per (pengajuan, siklus). Siklus file = siklus jenis filenya di
 * blueprint jenis pengajuan; siklus baris monev = siklus persen nama monevnya. BR-MON-01 — monev hanya untuk pengajuan
 * yang disetujui. Langkah ini yang melaporkan baris monev yang tidak bisa ditempatkan; langkah penilaian-monev tidak.
 */
final class ReportCycles
{
    private const STEP = MigrateMonevReports::NAME;

    /** @var array<int, array<int, array{monev: list<LegacyRow>, files: list<LegacyRow>}>> id pengajuan v1 => siklus => */
    private array $groups = [];

    /**
     * @param  array<int, int>  $types  id pengajuan v1 => id jenis v1
     * @param  array<int, V1Blueprint>  $blueprints  id jenis v1 =>
     * @param  array<int, int|null>  $percents  id monev v1 => persen
     */
    private function __construct(
        private readonly MigrationContext $context,
        private readonly MigratedSubmissions $submissions,
        private readonly ParentSubmissions $parents,
        private readonly array $types,
        private readonly array $blueprints,
        private readonly array $percents,
    ) {}

    /**
     * @return list<ReportCycle> urut pengajuan lalu siklus
     */
    public static function read(MigrationContext $context, MigratedSubmissions $submissions): array
    {
        $blueprints = array_map(V1Blueprint::from(...), TypeUsage::read($context, null));
        $percents = array_map(self::percentOf(...), self::readOnly($context, 'monevs'));
        $types = array_map(self::typeOf(...), self::readOnly($context, 'submissions'));
        $cycles = new self($context, $submissions, ParentSubmissions::load(), $types, $blueprints, $percents);
        $cycles->placeFiles();
        $cycles->placeMonevRows();

        return $cycles->cycles();
    }

    private static function percentOf(LegacyRow $monev): ?int
    {
        return MonevPercent::of(trim($monev->string('nama')));
    }

    private static function typeOf(LegacyRow $submission): int
    {
        return $submission->nullableInt('submission_type_id') ?? 0;
    }

    private function placeFiles(): void
    {
        foreach (ArchivedRows::read($this->context, 'submission_additional_files') as $original) {
            if (!RuleSkip::applies($this->context, self::STEP, $original)) {
                $file = $this->context->rules->apply($original);
                $this->place($file, 'files', $this->fileCycle($file));
            }
        }
    }

    private function placeMonevRows(): void
    {
        foreach (self::readOnly($this->context, 'submission_monevs') as $row) {
            $percent = $this->percents[$row->nullableInt('monev_id') ?? 0] ?? null;
            $this->place($row, 'monev', $percent === null ? null : $this->blueprintOf($row)?->cycleOf($percent));
        }
    }

    /**
     * @param  'monev'|'files'  $kind
     */
    private function place(LegacyRow $row, string $kind, ?int $cycle): void
    {
        $v1 = $row->int('submission_id');
        $parent = $this->submissions->find($v1);
        $reason = match (true) {
            $parent === null => [FindingCode::OrphanReference, 'pengajuan tidak dimigrasikan, baris dilewati'],
            ($this->parents->find($parent)['status'] ?? null) !== Approved::$name => [FindingCode::InvalidValue, 'monev pada pengajuan yang belum disetujui (BR-MON-01)'],
            $cycle === null => [FindingCode::OrphanReference, 'siklus monev tidak ada di jenis pengajuan ini, baris dilewati'],
            default => null,
        };
        if ($reason !== null) {
            $this->context->report->add(new Finding(self::STEP, $reason[0], $row->table(), $row->id(), $reason[1]));

            return;
        }
        $this->groups[$v1][$cycle] ??= ['monev' => [], 'files' => []];
        $this->groups[$v1][$cycle][$kind][] = $row;
    }

    private function fileCycle(LegacyRow $file): ?int
    {
        foreach ($this->blueprintOf($file)?->cycles() ?? [] as $cycle => $fields) {
            foreach ($fields as $field) {
                if ($field->fileTypeId === $file->nullableInt('file_type_id')) {
                    return $cycle;
                }
            }
        }

        return null;
    }

    private function blueprintOf(LegacyRow $row): ?V1Blueprint
    {
        return $this->blueprints[$this->types[$row->int('submission_id')] ?? 0] ?? null;
    }

    /**
     * @return list<ReportCycle>
     */
    private function cycles(): array
    {
        ksort($this->groups);
        $out = [];
        foreach ($this->groups as $v1 => $cycles) {
            ksort($cycles);
            foreach ($cycles as $cycle => $rows) {
                $out[] = new ReportCycle($v1, $this->types[$v1] ?? 0, $cycle, $rows['monev'], $rows['files']);
            }
        }

        return $out;
    }

    /**
     * Tabel yang diarsip dan dilaporkan langkah lain: berkas aturan diterapkan tanpa temuan ulang.
     *
     * @return array<int, LegacyRow>
     */
    private static function readOnly(MigrationContext $context, string $table): array
    {
        $out = [];
        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of($table, $raw);
            if ($context->rules->skipReason($table, $original->id()) === null) {
                $out[$original->id()] = $context->rules->apply($original);
            }
        }

        return $out;
    }
}
