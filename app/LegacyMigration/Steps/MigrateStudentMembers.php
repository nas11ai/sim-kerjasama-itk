<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Mahasiswa pengajuan v1 menjadi student_members (BR-SM-20: data, bukan akun). NIM unik per pengajuan: id terkecil masuk,
 * sisanya dilaporkan DuplicateRow. judul_ta tidak punya kolom v2 dan hanya diarsip. Nama prodi dibaca dari study_programs
 * (sudah diarsip MIG-2, tidak diarsip ulang).
 */
final class MigrateStudentMembers implements Step
{
    public const NAME = 'mahasiswa';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        $programs = $this->programNames($context);
        $seen = [];
        [$total, $written] = [0, 0];
        foreach ($context->source->table('submission_student_members')->orderBy('id')->get()->chunk(ChunkedCopy::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of('submission_student_members', $raw), $chunk->all());
            $rows = [];
            foreach ($originals as $original) {
                $row = $this->row($context, $submissions, $programs, $original);
                $key = $row === null ? null : $row['form_submission_id'].':'.$row['student_id'];
                if ($key !== null && isset($seen[$key])) {
                    $context->report->add(new Finding(self::NAME, FindingCode::DuplicateRow, 'submission_student_members', $original->id(), 'NIM ganda dalam satu pengajuan, baris dilewati'));
                } elseif ($key !== null) {
                    $seen[$key] = true;
                    $rows[] = $row;
                }
            }
            $rows === [] || DB::table('student_members')->insert($rows);
            $context->archive->archive('submission_student_members', $originals);
            $total += count($originals);
            $written += count($rows);
        }
        $context->report->count(new RowCount(self::NAME, 'submission_student_members', $total, 'student_members', $written));
    }

    /**
     * @param  array<int, string>  $programs
     * @return array{form_submission_id: int, name: string, student_id: string, study_program: string|null, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}|null
     */
    private function row(MigrationContext $context, MigratedSubmissions $submissions, array $programs, LegacyRow $original): ?array
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $row = $context->rules->apply($original);
        $submission = $submissions->find($row->int('submission_id'));
        if ($submission === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submission_student_members', $row->id(), 'pengajuan tidak dimigrasikan, baris dilewati'));

            return null;
        }

        return [
            'form_submission_id' => $submission, 'name' => trim($row->string('nama_mahasiswa')), 'student_id' => trim($row->string('nim')),
            'study_program' => $programs[$row->int('study_program_id')] ?? null,
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function programNames(MigrationContext $context): array
    {
        $names = [];
        foreach ($context->source->table('study_programs')->get(['id', 'nama']) as $raw) {
            $row = LegacyRow::of('study_programs', $raw);
            $names[$row->id()] = trim($row->string('nama'));
        }

        return $names;
    }
}
