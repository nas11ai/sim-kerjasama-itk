<?php

namespace App\LegacyMigration\Report;

/**
 * Laporan satu kali jalan: temuan, hitungan sumber vs target, dan kegagalan langkah.
 * Tidak memuat nilai sumber, jadi aman disimpan dan dibagikan.
 */
final class MigrationReport
{
    /** @var list<Finding> */
    private array $findings = [];

    /** @var list<array{step: string, source_table: string, source_rows: int, target_table: string, target_rows: int}> */
    private array $counts = [];

    /** @var list<array{step: string, message: string}> */
    private array $failures = [];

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
        $lines = ['# Laporan migrasi v1', ''];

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

        $lines[] = '## Hitungan sumber dan target';
        $lines[] = '';
        $lines[] = '| Langkah | Tabel sumber | Baris sumber | Tabel target | Baris target |';
        $lines[] = '| --- | --- | --- | --- | --- |';
        foreach ($this->counts as $row) {
            $lines[] = "| {$row['step']} | {$row['source_table']} | {$row['source_rows']} | {$row['target_table']} | {$row['target_rows']} |";
        }
        $lines[] = '';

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
            'failures' => $this->failures,
            'counts' => $this->counts,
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
