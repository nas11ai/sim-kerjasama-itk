<?php

namespace App\LegacyMigration\Report;

/**
 * Laporan satu kali jalan: temuan, hitungan baris, cakupan pemeriksaan, dan
 * kegagalan. Tidak memuat nilai sumber, hanya nama tabel/kolom, id, dan angka,
 * jadi aman disimpan dan dibagikan. Bagian yang kosong tidak ditulis.
 */
final class MigrationReport
{
    /** @var list<Finding> */
    private array $findings = [];

    /** @var list<RowCount> */
    private array $counts = [];

    /** @var list<array{source_table: string, rows: int}> */
    private array $sourceRows = [];

    /** @var list<array{check: string, detail: string}> */
    private array $notChecked = [];

    /** @var list<array{step: string, message: string}> */
    private array $failures = [];

    public function __construct(private readonly string $title = 'Laporan migrasi v1') {}

    public function add(Finding $finding): void
    {
        $this->findings[] = $finding;
    }

    public function count(RowCount $count): void
    {
        $this->counts[] = $count;
    }

    /**
     * Jumlah baris satu tabel sumber, supaya sumber yang terpulihkan sebagian terlihat.
     */
    public function sourceRows(string $sourceTable, int $rows): void
    {
        $this->sourceRows[] = ['source_table' => $sourceTable, 'rows' => $rows];
    }

    /**
     * Sesuatu yang tidak bisa diperiksa. $detail hanya nama tabel/kolom.
     */
    public function notChecked(string $check, string $detail): void
    {
        $this->notChecked[] = ['check' => $check, 'detail' => $detail];
    }

    public function fail(string $step, string $message): void
    {
        $this->failures[] = ['step' => $step, 'message' => $message];
    }

    public function hasFailures(): bool
    {
        return $this->failures !== [];
    }

    /**
     * @return list<Finding>
     */
    public function findings(): array
    {
        return $this->findings;
    }

    /**
     * @return list<Finding>
     */
    public function findingsOf(FindingCode $code): array
    {
        return array_values(array_filter(
            $this->findings,
            static fn (Finding $finding): bool => $finding->code === $code,
        ));
    }

    /**
     * @return array<string, int> kode temuan => jumlahnya, urut FindingCode, tanpa kode yang nol
     */
    public function totals(): array
    {
        $totals = [];
        foreach (FindingCode::cases() as $code) {
            $total = count($this->findingsOf($code));
            if ($total > 0) {
                $totals[$code->value] = $total;
            }
        }

        return $totals;
    }

    public function toMarkdown(): string
    {
        $totals = $this->totals();
        $summary = array_map(static fn (string $code, int $total): array => [$code, $total], array_keys($totals), $totals);

        return implode("\n", [
            "# {$this->title}",
            '',
            ...ReportMarkdown::section('Kegagalan', array_map(
                static fn (array $failure): string => "- {$failure['step']}: ".ReportMarkdown::escape($failure['message']),
                $this->failures,
            )),
            ...ReportMarkdown::section('Ringkasan temuan', ReportMarkdown::table(['Kode', 'Jumlah'], $summary)),
            ...ReportMarkdown::tableSection('Baris sumber per tabel', ['Tabel sumber', 'Baris'], array_map(
                static fn (array $row): array => [$row['source_table'], $row['rows']],
                $this->sourceRows,
            )),
            ...ReportMarkdown::tableSection(
                'Hitungan sumber dan target',
                ['Langkah', 'Tabel sumber', 'Baris sumber', 'Tabel target', 'Baris target'],
                array_map(static fn (RowCount $count): array => $count->cells(), $this->counts),
            ),
            ...ReportMarkdown::section('Tidak diperiksa', array_map(
                static fn (array $item): string => "- {$item['check']}: ".ReportMarkdown::escape($item['detail']),
                $this->notChecked,
            )),
            ...$this->findingSections(),
        ]);
    }

    public function toJson(): string
    {
        return json_encode([
            'title' => $this->title,
            'failures' => $this->failures,
            'source_rows' => $this->sourceRows,
            'counts' => array_map(static fn (RowCount $count): array => $count->toArray(), $this->counts),
            'not_checked' => $this->notChecked,
            'findings' => array_map(static fn (Finding $finding): array => [
                'step' => $finding->step,
                'code' => $finding->code->value,
                'source_table' => $finding->sourceTable,
                'source_id' => $finding->sourceId,
                'source_column' => $finding->column,
                'detail' => $finding->detail,
            ], $this->findings),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return list<string> satu bagian per kode temuan yang punya isi
     */
    private function findingSections(): array
    {
        $lines = [];
        foreach (FindingCode::cases() as $code) {
            $lines = [...$lines, ...ReportMarkdown::section("{$code->label()} ({$code->value})", array_map(
                static fn (Finding $finding): string => "- {$finding->reference()}: ".ReportMarkdown::escape($finding->detail),
                $this->findingsOf($code),
            ))];
        }

        return $lines;
    }
}
