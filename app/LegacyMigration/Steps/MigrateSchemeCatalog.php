<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\Exceptions\MissingSchemeLimits;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\SchemeLimits;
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

    private const SCHEMES = 'schemes';

    private const JOIN = 'scheme_level_of_technology_readinesses';

    private const LEVELS = 'level_of_technology_readinesses';

    private const TRL = 'technology_readiness_levels';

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
        $this->migrateAllowedLevels($context);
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

            if ($this->skipped($context, $original)) {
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
        $derivable = null;

        foreach ($context->source->table(self::SCHEMES)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of(self::SCHEMES, $raw);
            $sourceRows[] = $original;

            if ($this->skipped($context, $original)) {
                continue;
            }

            $row = $context->rules->apply($original);
            $active = $row->bool('is_active');

            $limits = $this->limits->for($row->id());
            if ($limits === null && $active) {
                $missing[] = $row->id();

                continue;
            }
            if ($limits === null) {
                $derivable ??= $this->deriveFromSubmissions($context);
                $limits = $derivable[$row->id()] ?? ['max_budget' => 1, 'max_members' => 1];
                $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, self::SCHEMES, $row->id(), 'batas skema diturunkan dari pengajuan v1'));
                $limits['duration_months'] = self::DEFAULT_DURATION_MONTHS;
            }

            // Jenis dicatat sebelum skema, jadi null di v1 tetap null dan id yang ada pasti terpetakan.
            $typeId = $row->nullableInt('scheme_type_id');
            $submissionTypeId = $row->nullableInt('submission_type_id');

            $schemeId = DB::table(self::SCHEMES)->insertGetId([
                'scheme_type_id' => $typeId === null ? null : $context->ids->require('scheme_types', $typeId, 'scheme_types'),
                'submission_type_id' => $submissionTypeId === null ? null : $context->ids->require('submission_types', $submissionTypeId, 'submission_types'),
                'name' => trim($row->string('nama')),
                'code' => 'V1-'.$row->id(),
                'max_budget' => $limits['max_budget'],
                'max_members' => $limits['max_members'],
                'duration_months' => $limits['duration_months'],
                'is_active' => $active,
                'rules' => null,
                'created_at' => $row->utcDateTime('created_at'),
                'updated_at' => $row->utcDateTime('updated_at'),
            ]);

            $context->ids->record(self::SCHEMES, $row->id(), self::SCHEMES, $schemeId);
            $mapped++;
        }

        // Semua baris diperiksa dulu supaya pemilik mendapat daftar lengkap sekali jalan.
        if ($missing !== []) {
            throw MissingSchemeLimits::for($missing);
        }

        $context->archive->archive(self::SCHEMES, $sourceRows);
        $context->report->count(new RowCount(self::NAME, self::SCHEMES, count($sourceRows), self::SCHEMES, $mapped));
    }

    /**
     * Batas terbesar per skema v1. Maksimum dihitung di PHP, bukan SQL MAX, supaya
     * kolom teks di fixture dan di MariaDB berperilaku sama.
     *
     * @return array<int, array{max_budget: int, max_members: int}>
     */
    private function deriveFromSubmissions(MigrationContext $context): array
    {
        $derived = [];

        foreach ($context->source->table('submissions')->orderBy('id')->get(['id', 'scheme_id', 'total_dana', 'jumlah_anggota']) as $raw) {
            $row = LegacyRow::of('submissions', $raw);
            $schemeId = $row->nullableInt('scheme_id');
            if ($schemeId === null) {
                continue;
            }

            $current = $derived[$schemeId] ?? ['max_budget' => 1, 'max_members' => 1];
            $derived[$schemeId] = [
                'max_budget' => max($current['max_budget'], $this->rupiah($row)),
                'max_members' => max($current['max_members'], $row->nullableInt('jumlah_anggota') ?? 0),
            ];
        }

        return $derived;
    }

    /**
     * total_dana v1 bisa '15000000.00'. Pecahan bukan nol ditolak: rupiah v2 bilangan bulat.
     */
    private function rupiah(LegacyRow $row): int
    {
        $text = $row->nullableString('total_dana');
        if ($text === null || $text === '') {
            return 0;
        }
        if (preg_match('/\A0*(\d+)(?:\.0+)?\z/', $text, $match) !== 1) {
            throw InvalidLegacyValue::in($row->table(), $row->id(), 'total_dana', 'bukan rupiah bulat');
        }
        $amount = (int) $match[1];
        if ((string) $amount !== $match[1]) {
            throw InvalidLegacyValue::in($row->table(), $row->id(), 'total_dana', 'di luar jangkauan bilangan bulat');
        }

        return $amount;
    }

    private function migrateAllowedLevels(MigrationContext $context): void
    {
        $trlIds = $this->trlIds();
        $ranges = $this->readRanges($context);

        $sourceRows = [];
        $written = 0;

        foreach ($context->source->table(self::JOIN)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of(self::JOIN, $raw);
            $sourceRows[] = $original;

            if ($this->skipped($context, $original)) {
                continue;
            }

            $row = $context->rules->apply($original);
            $schemeId = $context->ids->find(self::SCHEMES, $row->int('scheme_id'), self::SCHEMES);
            $levelRowId = $row->int('level_of_technology_readiness_id');
            if ($schemeId === null || !array_key_exists($levelRowId, $ranges)) {
                $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, self::JOIN, $row->id(), 'skema atau tingkat TKT tidak terpetakan'));

                continue;
            }

            // Pasangan ganda dari rentang yang tumpang tindih dibuang oleh insertOrIgnore (primary key).
            foreach ($ranges[$levelRowId] as $level) {
                $written += DB::table('scheme_allowed_trls')->insertOrIgnore(['scheme_id' => $schemeId, 'trl_id' => $trlIds[$level]]);
            }
        }

        $context->archive->archive(self::JOIN, $sourceRows);
        $context->report->count(new RowCount(self::NAME, self::JOIN, count($sourceRows), 'scheme_allowed_trls', $written));
    }

    /**
     * Rentang tiap baris TKT v1: "4-6" menjadi [4, 5, 6], "-" menjadi []. Bentuk lain dilaporkan dan tidak ada rentangnya.
     *
     * @return array<int, list<int>> id baris v1 => level
     */
    private function readRanges(MigrationContext $context): array
    {
        $sourceRows = [];
        $ranges = [];

        foreach ($context->source->table(self::LEVELS)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of(self::LEVELS, $raw);
            $sourceRows[] = $original;

            if ($this->skipped($context, $original)) {
                continue;
            }

            $row = $context->rules->apply($original);
            $text = trim($row->string('tingkat'));

            if ($text === '-') {
                $ranges[$row->id()] = [];

                continue;
            }
            if (preg_match('/\A(\d)-(\d)\z/', $text, $match) !== 1 || (int) $match[1] < 1 || (int) $match[1] > (int) $match[2]) {
                $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, self::LEVELS, $row->id(), 'tingkat bukan rentang TKT'));

                continue;
            }
            $ranges[$row->id()] = range((int) $match[1], (int) $match[2]);
        }

        $context->archive->archive(self::LEVELS, $sourceRows);
        $context->report->count(new RowCount(self::NAME, self::LEVELS, count($sourceRows), self::TRL, count($ranges)));

        return $ranges;
    }

    /**
     * @return array<int, int> level 1..9 => id technology_readiness_levels
     */
    private function trlIds(): array
    {
        $ids = [];
        foreach (DB::table(self::TRL)->orderBy('level')->get(['id', 'level']) as $raw) {
            $row = LegacyRow::of(self::TRL, $raw);
            $ids[$row->int('level')] = $row->id();
        }

        for ($level = 1; $level <= 9; $level++) {
            if (!array_key_exists($level, $ids)) {
                throw MissingReferenceData::for(self::TRL, 'TKT 1-9');
            }
        }

        return $ids;
    }

    private function skipped(MigrationContext $context, LegacyRow $row): bool
    {
        $reason = $context->rules->skipReason($row->table(), $row->id());
        if ($reason === null) {
            return false;
        }
        $context->report->add(new Finding(self::NAME, FindingCode::SkippedByRule, $row->table(), $row->id(), $reason));

        return true;
    }

    private function findByName(string $table, string $name): ?int
    {
        $row = DB::table($table)->where('name', $name)->orderBy('id')->first(['id']);

        return $row === null ? null : LegacyRow::of($table, $row)->id();
    }
}
