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

    /** @var list<array{step: string, source_table: string, source_rows: int, target_table: string, target_rows: int}> */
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

    public function count(string $step, string $sourceTable, int $sourceRows, string $targetTable, int $targetRows): void
    {
        $this->counts[] = [
            'step' => $step,
            'source_table' => $sourceTable,
            'source_rows' => $sourceRows,
            'target_table' => $targetTable,
            'target_rows' => $targetRows,
        ];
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

    public function toMarkdown(): string
    {
        $lines = ["# {$this->title}", ''];

        if ($this->failures !== []) {
            $lines[] = '## Kegagalan';
            $lines[] = '';
            foreach ($this->failures as $failure) {
                $lines[] = "- {$failure['step']}: {$failure['message']}";
            }
            $lines[] = '';
        }

        $lines[] = '## Ringkasan temuan';
        $lines[] = '';
        $lines[] = '| Kode | Jumlah |';
        $lines[] = '| --- | --- |';
        foreach (FindingCode::cases() as $code) {
            $total = count($this->findingsOf($code));
            if ($total > 0) {
                $lines[] = "| {$code->value} | {$total} |";
            }
        }
        $lines[] = '';

        if ($this->sourceRows !== []) {
            $lines[] = '## Baris sumber per tabel';
            $lines[] = '';
            $lines[] = '| Tabel sumber | Baris |';
            $lines[] = '| --- | --- |';
            foreach ($this->sourceRows as $row) {
                $lines[] = "| {$row['source_table']} | {$row['rows']} |";
            }
            $lines[] = '';
        }

        if ($this->counts !== []) {
            $lines[] = '## Hitungan sumber dan target';
            $lines[] = '';
            $lines[] = '| Langkah | Tabel sumber | Baris sumber | Tabel target | Baris target |';
            $lines[] = '| --- | --- | --- | --- | --- |';
            foreach ($this->counts as $row) {
                $lines[] = "| {$row['step']} | {$row['source_table']} | {$row['source_rows']} | {$row['target_table']} | {$row['target_rows']} |";
            }
            $lines[] = '';
        }

        if ($this->notChecked !== []) {
            $lines[] = '## Tidak diperiksa';
            $lines[] = '';
            foreach ($this->notChecked as $item) {
                $lines[] = "- {$item['check']}: {$item['detail']}";
            }
            $lines[] = '';
        }

        foreach (FindingCode::cases() as $code) {
            $group = $this->findingsOf($code);
            if ($group === []) {
                continue;
            }
            $lines[] = "## {$code->label()} ({$code->value})";
            $lines[] = '';
            foreach ($group as $finding) {
                $lines[] = "- {$finding->reference()}: {$finding->detail}";
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    public function toJson(): string
    {
        return json_encode([
            'title' => $this->title,
            'failures' => $this->failures,
            'source_rows' => $this->sourceRows,
            'counts' => $this->counts,
            'not_checked' => $this->notChecked,
            'findings' => array_map(static fn (Finding $finding): array => [
                'step' => $finding->step,
                'code' => $finding->code->value,
                'source_table' => $finding->sourceTable,
                'source_id' => $finding->sourceId,
                'detail' => $finding->detail,
            ], $this->findings),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
