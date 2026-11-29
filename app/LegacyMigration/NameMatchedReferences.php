<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Report\RowCount;
use Closure;

/**
 * Data acuan v1 yang dipetakan ke tabel v2 menurut nama (kolom `nama`, dipangkas): baris
 * yang dilewati aturan tidak dipetakan, yang lain dicari dulu lalu dibuat bila belum ada.
 * Pemetaan id, arsip, dan hitungan baris dicatat di sini, sekali untuk semua langkah acuan.
 */
final class NameMatchedReferences
{
    public function __construct(
        private readonly MigrationContext $context,
        private readonly string $step,
    ) {}

    /**
     * @param  Closure(string, LegacyRow): ?int  $find  id v2 yang sudah ada untuk nama itu
     * @param  Closure(string, LegacyRow): int  $create  membuat baris v2 dan mengembalikan id-nya
     */
    public function map(
        string $sourceTable,
        string $targetTable,
        Closure $find,
        Closure $create,
    ): void {
        $sourceRows = [];
        $mapped = 0;

        foreach ($this->context->source->table($sourceTable)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of($sourceTable, $raw);
            $sourceRows[] = $original;

            if (RuleSkip::applies($this->context, $this->step, $original)) {
                continue;
            }

            $row = $this->context->rules->apply($original);
            $name = trim($row->string('nama'));

            $this->context->ids->record($sourceTable, $row->id(), $targetTable, $find($name, $row) ?? $create($name, $row));
            $mapped++;
        }

        $this->context->archive->archive($sourceTable, $sourceRows);
        $this->context->report->count(new RowCount($this->step, $sourceTable, count($sourceRows), $targetTable, $mapped));
    }
}
