<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Exceptions\MissingSchemeLimits;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\SchemeLimits;
use App\LegacyMigration\Schemes\AllowedLevels;
use App\LegacyMigration\Schemes\RuleSkip;
use App\LegacyMigration\Schemes\SubmissionLimits;
use App\LegacyMigration\Step;
use Illuminate\Support\Facades\DB;

/**
 * Katalog skema v1: jenis pengajuan, jenis skema, skema, dan TKT yang diizinkan.
 * Skema aktif wajib punya batas dari pemilik (SchemeLimits); skema nonaktif memakai
 * batas pemilik bila ada, selain itu diturunkan dari pengajuan v1 dan dilaporkan.
 */
final class MigrateSchemeCatalog implements Step
{
    public const NAME = 'skema';

    private const DEFAULT_DURATION_MONTHS = 12;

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
        $sourceRows = [];
        $mapped = 0;

        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of($table, $raw);
            $sourceRows[] = $original;
            if (RuleSkip::applies($context, self::NAME, $original)) {
                continue;
            }

            $row = $context->rules->apply($original);
            $name = trim($row->string('nama'));
            $typeId = $this->findByName($table, $name) ?? DB::table($table)->insertGetId([
                'name' => $name,
                'is_active' => true,
                'created_at' => $row->utcDateTime('created_at'),
                'updated_at' => $row->utcDateTime('updated_at'),
            ]);

            $context->ids->record($table, $row->id(), $table, $typeId);
            $mapped++;
        }

        $context->archive->archive($table, $sourceRows);
        $context->report->count(new RowCount(self::NAME, $table, count($sourceRows), $table, $mapped));
    }

    private function migrateSchemes(MigrationContext $context): void
    {
        $sourceRows = [];
        $mapped = 0;
        $missing = [];
        $derived = null;

        foreach ($context->source->table('schemes')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('schemes', $raw);
            $sourceRows[] = $original;
            if (RuleSkip::applies($context, self::NAME, $original)) {
                continue;
            }

            $row = $context->rules->apply($original);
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
     * Batas pemilik; skema nonaktif tanpa batas pemilik diturunkan dari pengajuan v1 (dibaca sekali, lalu disimpan di $derived).
     * Null bila skema aktif belum punya batas.
     *
     * @param  array<int, array{max_budget: int, max_members: int}>|null  $derived
     * @return array{max_budget: int, max_members: int, duration_months: int}|null
     */
    private function limitsFor(MigrationContext $context, LegacyRow $row, ?array &$derived): ?array
    {
        $owner = $this->limits->for($row->id());
        if ($owner !== null || $row->bool('is_active')) {
            return $owner;
        }

        $derived ??= SubmissionLimits::bySchemeId($context);
        $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, 'schemes', $row->id(), 'batas skema diturunkan dari pengajuan v1'));

        return ($derived[$row->id()] ?? ['max_budget' => 1, 'max_members' => 1]) + ['duration_months' => self::DEFAULT_DURATION_MONTHS];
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
