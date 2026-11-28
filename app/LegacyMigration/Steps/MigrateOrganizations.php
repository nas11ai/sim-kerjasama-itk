<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Step;
use Illuminate\Support\Facades\DB;

/**
 * Jurusan dan prodi v1 dipetakan ke pohon organisasi v2 menurut nama. Pohon v2 diisi
 * ReferenceDataSeeder; hanya yang tidak ada di sana dibuat (dan dilaporkan).
 */
final class MigrateOrganizations implements Step
{
    public const NAME = 'organisasi';

    private const TABLE = 'organizations';

    /** Nama v1 untuk "seluruh institusi" (fakultas dan prodi bernama ITK). */
    private const INSTITUTION_NAME = 'ITK';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $institutionId = $this->institutionId();

        $this->migrate($context, 'faculties', $institutionId, static fn (LegacyRow $row): int => $institutionId);
        $this->migrate(
            $context,
            'study_programs',
            $institutionId,
            static fn (LegacyRow $row): int => $context->ids->require('faculties', $row->int('faculty_id'), self::TABLE),
        );
    }

    /**
     * @param  callable(LegacyRow): int  $parentFor  induk organisasi baru bila nama tidak ditemukan
     */
    private function migrate(MigrationContext $context, string $table, int $institutionId, callable $parentFor): void
    {
        $type = $table === 'faculties' ? 'department' : 'study_program';
        $sourceRows = [];
        $mapped = 0;

        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of($table, $raw);
            $sourceRows[] = $original;

            $reason = $context->rules->skipReason($table, $original->id());
            if ($reason !== null) {
                $context->report->add(new Finding(self::NAME, FindingCode::SkippedByRule, $table, $original->id(), $reason));

                continue;
            }

            $row = $context->rules->apply($original);
            $name = trim($row->string('nama'));

            $organizationId = $name === self::INSTITUTION_NAME
                ? $institutionId
                : $this->findByName($type, $name) ?? $this->create($context, $row, $parentFor($row));

            $context->ids->record($table, $row->id(), self::TABLE, $organizationId);
            $mapped++;
        }

        $context->archive->archive($table, $sourceRows);
        $context->report->count(new RowCount(self::NAME, $table, count($sourceRows), self::TABLE, $mapped));
    }

    private function institutionId(): int
    {
        $ids = DB::table(self::TABLE)->where('type', 'institution')->pluck('id');
        if ($ids->count() !== 1) {
            throw MissingReferenceData::for(self::TABLE, 'institusi');
        }

        return LegacyRow::of(self::TABLE, (object) ['id' => $ids->first()])->id();
    }

    private function findByName(string $type, string $name): ?int
    {
        $row = DB::table(self::TABLE)->where('type', $type)->where('name', $name)->orderBy('id')->first(['id']);

        return $row === null ? null : LegacyRow::of(self::TABLE, $row)->id();
    }

    private function create(MigrationContext $context, LegacyRow $row, int $parentId): int
    {
        $isFaculty = $row->table() === 'faculties';
        $type = $isFaculty ? 'department' : 'study_program';

        $id = DB::table(self::TABLE)->insertGetId([
            'name' => trim($row->string('nama')),
            'type' => $type,
            'parent_id' => $parentId,
            'is_active' => true,
            'metadata' => json_encode(['legacy' => [$isFaculty ? 'faculty_id' : 'study_program_id' => $row->id()]], JSON_THROW_ON_ERROR),
            'created_at' => $row->utcDateTime('created_at'),
            'updated_at' => $row->utcDateTime('updated_at'),
        ]);

        $context->report->add(new Finding(self::NAME, FindingCode::CreatedReference, $row->table(), $row->id(), "organisasi {$type} dibuat karena nama tidak ada di v2"));

        return $id;
    }
}
