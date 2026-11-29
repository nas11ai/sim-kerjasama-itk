<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\Exceptions\MissingMigrateReport;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\FindingCode;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Laporan JSON legacy:migrate yang diperiksa legacy:verify: hitungan, temuan (tanpa detail), dan ada tidaknya kegagalan.
 */
final readonly class MigrateReportJson
{
    private const LATEST = '/\Alegacy-migration\/migrate-\d{8}-\d{6}\.json\z/';

    /**
     * @param  list<array{step: string, source_table: string, source_rows: int, target_table: string, target_rows: int}>  $counts
     * @param  list<array{step: string, code: ?FindingCode, source_table: string, source_id: ?int, source_column: ?string}>  $findings
     */
    private function __construct(
        private array $counts,
        private array $findings,
        private bool $failed,
    ) {}

    public static function read(string $path): self
    {
        if (!File::isFile($path)) {
            throw MissingMigrateReport::notFound();
        }

        return self::fromJson(File::get($path));
    }

    /**
     * Berkas migrate-*.json terbaru di disk `local`; nama memuat waktu Ymd-His, jadi urutan nama = urutan waktu.
     */
    public static function latest(): self
    {
        $disk = Storage::disk('local');
        $names = [];
        foreach ($disk->files('legacy-migration') as $name) {
            if (is_string($name) && preg_match(self::LATEST, $name) === 1) {
                $names[] = $name;
            }
        }
        if ($names === []) {
            throw MissingMigrateReport::notFound();
        }

        return self::fromJson($disk->get(max($names)) ?? '');
    }

    public static function fromJson(string $json): self
    {
        $document = json_decode($json, false);
        if (!is_object($document)) {
            throw MissingMigrateReport::malformed('bukan objek JSON');
        }
        $counts = array_map(static fn (LegacyRow $row): array => [
            'step' => $row->string('step'), 'source_table' => $row->string('source_table'), 'source_rows' => $row->int('source_rows'),
            'target_table' => $row->string('target_table'), 'target_rows' => $row->int('target_rows'),
        ], self::rows($document, 'counts'));
        $findings = array_map(static fn (LegacyRow $row): array => [
            'step' => $row->string('step'), 'code' => FindingCode::tryFrom($row->string('code')),
            'source_table' => $row->string('source_table'), 'source_id' => $row->nullableInt('source_id'),
            'source_column' => $row->has('source_column') ? $row->nullableString('source_column') : null,
        ], self::rows($document, 'findings'));

        return new self($counts, $findings, self::rows($document, 'failures') !== []);
    }

    /**
     * @return list<array{step: string, source_table: string, source_rows: int, target_table: string, target_rows: int}>
     */
    public function counts(): array
    {
        return $this->counts;
    }

    /**
     * Id sumber berbeda yang punya temuan dengan salah satu kode; temuan tanpa id (ringkasan) tidak dihitung.
     *
     * @param  list<FindingCode>  $codes
     * @return array<int, true> id sumber
     */
    public function findingIds(string $step, string $sourceTable, array $codes): array
    {
        $ids = [];
        foreach ($this->findings as $finding) {
            $matches = $finding['step'] === $step && $finding['source_table'] === $sourceTable && in_array($finding['code'], $codes, true);
            if ($matches && $finding['source_id'] !== null) {
                $ids[$finding['source_id']] = true;
            }
        }

        return $ids;
    }

    /**
     * Kolom v1 per id sumber dari temuan berkolom dengan salah satu kode (B37: pencocokan per kolom).
     *
     * @param  list<FindingCode>  $codes
     * @return array<int, array<string, true>> id sumber => kolom v1
     */
    public function findingColumns(string $step, string $sourceTable, array $codes): array
    {
        $columns = [];
        foreach ($this->findings as $finding) {
            $matches = $finding['step'] === $step && $finding['source_table'] === $sourceTable && in_array($finding['code'], $codes, true);
            if ($matches && $finding['source_id'] !== null && $finding['source_column'] !== null) {
                $columns[$finding['source_id']][$finding['source_column']] = true;
            }
        }

        return $columns;
    }

    public function failed(): bool
    {
        return $this->failed;
    }

    /**
     * @return list<LegacyRow>
     */
    private static function rows(object $document, string $section): array
    {
        $entries = get_object_vars($document)[$section] ?? null;
        if (!is_array($entries)) {
            throw MissingMigrateReport::malformed("{$section} bukan daftar");
        }
        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = is_object($entry) ? LegacyRow::of($section, $entry) : throw MissingMigrateReport::malformed("isi {$section} bukan objek");
        }

        return $rows;
    }
}
