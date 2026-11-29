<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Exceptions\MissingSchemeLimits;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\NameMatchedReferences;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\SchemeLimits;
use App\LegacyMigration\Schemes\AllowedLevels;
use App\LegacyMigration\Schemes\DerivedSchemeLimits;
use App\LegacyMigration\Step;
use Illuminate\Support\Facades\DB;

/**
 * Katalog skema v1: jenis pengajuan, jenis skema, skema, dan TKT yang diizinkan.
 * Batas skema dari pemilik (SchemeLimits) bila ada, selain itu diturunkan dari dump v1 dan dilaporkan
 * (DerivedSchemeLimits); skema aktif tanpa bukti menghentikan langkah.
 */
final class MigrateSchemeCatalog implements Step
{
    public const NAME = 'skema';

    public function __construct(private readonly SchemeLimits $limits) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $this->migrateTypes($context, 'submission_types');
        $this->migrateTypes($context, 'scheme_types');
        $this->migrateSchemes($context);
        (new AllowedLevels(self::NAME))->migrate($context);
    }

    /**
     * Jenis dicocokkan menurut nama; yang belum ada dibuat aktif.
     */
    private function migrateTypes(MigrationContext $context, string $table): void
    {
        (new NameMatchedReferences($context, self::NAME))->map(
            $table,
            $table,
            fn (string $name): ?int => $this->findByName($table, $name),
            static fn (string $name, LegacyRow $row): int => DB::table($table)->insertGetId([
                'name' => $name,
                'is_active' => true,
                'created_at' => $row->utcDateTime('created_at'),
                'updated_at' => $row->utcDateTime('updated_at'),
            ]),
        );
    }

    private function migrateSchemes(MigrationContext $context): void
    {
        $sourceRows = [];
        $kept = [];
        foreach ($context->source->table('schemes')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('schemes', $raw);
            $sourceRows[] = $original;
            if (!RuleSkip::applies($context, self::NAME, $original)) {
                $kept[] = $context->rules->apply($original);
            }
        }

        $derived = new DerivedSchemeLimits($context, $kept);
        $mapped = 0;
        $missing = [];
        foreach ($kept as $row) {
            $limits = $this->limitsFor($context, $row, $derived);
            if ($limits === null) {
                $missing[] = $row->id();

                continue;
            }

            $this->insertScheme($context, $row, $limits);
            $mapped++;
        }

        // Semua baris diperiksa dulu supaya pemilik mendapat daftar lengkap sekali jalan.
        if ($missing !== []) {
            throw MissingSchemeLimits::for($missing);
        }

        $context->archive->archive('schemes', $sourceRows);
        $context->report->count(new RowCount(self::NAME, 'schemes', count($sourceRows), 'schemes', $mapped));
    }

    /**
     * Batas pemilik bila ada; selain itu diturunkan dari dump v1 dan dilaporkan (keputusan pemilik P1).
     * Null bila skema aktif tidak punya bukti untuk diturunkan.
     *
     * @return array{max_budget: int, max_members: int, duration_months: int}|null
     */
    private function limitsFor(MigrationContext $context, LegacyRow $row, DerivedSchemeLimits $derived): ?array
    {
        $owner = $this->limits->for($row->id());
        if ($owner !== null) {
            return $owner;
        }

        $limits = $derived->for($row);
        if ($limits === null) {
            return null;
        }

        $detail = $row->bool('is_active')
            ? "batas skema aktif diturunkan dari v1 (dana {$limits['max_budget']}, anggota {$limits['max_members']}, {$limits['duration_months']} bulan); sesuaikan di Konfigurasi Skema bila pedoman LPPM berbeda"
            : 'batas skema diturunkan dari pengajuan v1';
        $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, 'schemes', $row->id(), $detail));

        return $limits;
    }

    /**
     * @param  array{max_budget: int, max_members: int, duration_months: int}  $limits
     */
    private function insertScheme(MigrationContext $context, LegacyRow $row, array $limits): void
    {
        $typeId = $row->nullableInt('scheme_type_id');
        $submissionTypeId = $row->nullableInt('submission_type_id');

        $schemeId = DB::table('schemes')->insertGetId([
            'scheme_type_id' => $typeId === null ? null : $context->ids->require('scheme_types', $typeId, 'scheme_types'),
            'submission_type_id' => $submissionTypeId === null ? null : $context->ids->require('submission_types', $submissionTypeId, 'submission_types'),
            'name' => trim($row->string('nama')),
            'code' => 'V1-'.$row->id(),
            'rules' => null,
            'is_active' => $row->bool('is_active'),
            'created_at' => $row->utcDateTime('created_at'),
            'updated_at' => $row->utcDateTime('updated_at'),
            ...$limits,
        ]);

        $context->ids->record('schemes', $row->id(), 'schemes', $schemeId);
    }

    private function findByName(string $table, string $name): ?int
    {
        $row = DB::table($table)->where('name', $name)->orderBy('id')->first(['id']);

        return $row === null ? null : LegacyRow::of($table, $row)->id();
    }
}
