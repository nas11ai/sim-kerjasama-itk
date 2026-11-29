<?php

namespace App\LegacyMigration\Periods;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigratePeriods;

/**
 * Nama periode v2 (unik, muat di kolom) dari nama v1 yang di-trim. Nama kembar diberi akhiran id v1 (keputusan
 * builder 6); nama yang terlalu panjang dipotong sebelum akhiran supaya akhiran tetap utuh.
 */
final class PeriodNames
{
    /**
     * @param  array<string, int>  $counts  nama v1 yang di-trim dan dipotong ke kolom => jumlah periode bernama itu
     */
    private function __construct(
        private readonly MigrationContext $context,
        private readonly ColumnText $text,
        private readonly array $counts,
    ) {}

    /**
     * @param  list<LegacyRow>  $rows  baris submission_periods sesudah berkas aturan
     */
    public static function of(MigrationContext $context, array $rows): self
    {
        $text = new ColumnText($context, MigratePeriods::NAME);
        $length = $text->length('submission_periods.name');
        // B31 c — dihitung pada nama yang akan disimpan, jadi dua nama berbeda yang sama sesudah dipotong ikut kembar.
        $stored = static fn (LegacyRow $row): string => self::stored(trim($row->string('period')), $length);
        $counts = array_count_values(array_map($stored, $rows));

        return new self($context, $text, $counts);
    }

    public function name(LegacyRow $row): string
    {
        $name = trim($row->string('period'));
        if (($this->counts[self::stored($name, $this->text->length('submission_periods.name'))] ?? 0) <= 1) {
            return $this->text->fit($row, 'submission_periods.name', $name);
        }
        $suffix = " (v1 #{$row->id()})";
        $this->context->report->add(new Finding(MigratePeriods::NAME, FindingCode::DerivedValue, 'submission_periods', $row->id(), 'nama periode ganda diberi akhiran id v1'));

        return $this->text->fit($row, 'submission_periods.name', $name, mb_strlen($suffix)).$suffix;
    }

    private static function stored(string $name, ?int $length): string
    {
        return $length === null ? $name : mb_substr($name, 0, $length);
    }
}
