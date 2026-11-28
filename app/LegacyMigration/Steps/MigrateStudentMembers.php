<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\StudentRows;
use Illuminate\Support\Facades\DB;

/**
 * Mahasiswa pengajuan v1 menjadi student_members (BR-SM-20: data, bukan akun). NIM unik per pengajuan: id terkecil masuk,
 * sisanya dilaporkan DuplicateRow. judul_ta tidak punya kolom v2 dan hanya diarsip. Barisnya dibentuk StudentRows.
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
        $students = StudentRows::load($context);
        $seen = [];
        [$total, $written] = [0, 0];
        foreach ($context->source->table('submission_student_members')->orderBy('id')->get()->chunk(ChunkedCopy::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of('submission_student_members', $raw), $chunk->all());
            $rows = [];
            foreach ($originals as $original) {
                $row = $students->of($original);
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
}
