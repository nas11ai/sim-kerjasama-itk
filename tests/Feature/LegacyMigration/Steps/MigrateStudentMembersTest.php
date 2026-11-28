<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateStudentMembers;
use App\Models\FormSubmission;
use App\Models\StudentMember;
use Illuminate\Support\Facades\DB;

function migStudentFixture(): FormSubmission
{
    legacyFixture('submissions', 'submission_student_members', 'study_programs');
    legacyInsert('study_programs', [['id' => 7, 'faculty_id' => 1, 'nama' => 'Teknik Informatika']]);
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 1]]);
    $submission = FormSubmission::factory()->create();
    app(IdMap::class)->record('submissions', 10, 'form_submissions', $submission->id);

    return $submission;
}

/** @param  array<string, scalar|null>  $overrides */
function studentRow(int $id, string $nim, array $overrides = []): array
{
    return array_merge(['id' => $id, 'submission_id' => 10, 'study_program_id' => 7, 'nama_mahasiswa' => "  Mhs {$id} ", 'nim' => $nim,
        'judul_ta' => 'TA', 'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00'], $overrides);
}

function studentRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateStudentMembers)->run($context);

    return $context;
}

it('keeps the first student per NIM in a submission', function () {
    $submission = migStudentFixture();
    legacyInsert('submission_student_members', [studentRow(1, '1111'), studentRow(2, ' 1111 '), studentRow(3, '2222')]);

    $context = studentRun();

    $rows = StudentMember::query()->where('form_submission_id', $submission->id)->orderBy('student_id')->get();
    expect($rows->pluck('name')->all())->toBe(['Mhs 1', 'Mhs 3'])
        ->and($rows->pluck('student_id')->all())->toBe(['1111', '2222'])
        ->and(ids($context->report, FindingCode::DuplicateRow))->toBe([2]);
});

it('writes the v1 study program name for students', function () {
    migStudentFixture();
    legacyInsert('submission_student_members', [studentRow(1, '1111'), studentRow(2, '2222', ['study_program_id' => 99])]);

    studentRun();

    expect(StudentMember::query()->orderBy('student_id')->pluck('study_program')->all())->toBe(['Teknik Informatika', null]);
});

it('[B31-d] applies the rule book to study program rows', function () {
    migStudentFixture();
    legacyInsert('study_programs', [['id' => 8, 'faculty_id' => 1, 'nama' => 'Fisika']]);
    legacyInsert('submission_student_members', [studentRow(1, '1111'), studentRow(2, '2222', ['study_program_id' => 8])]);
    $rules = RuleBook::fromArray(['skip' => ['study_programs' => [7 => 'uji']], 'fix' => []]);

    (new MigrateStudentMembers)->run(legacyContext(rules: $rules));

    expect(StudentMember::query()->orderBy('student_id')->pluck('study_program')->all())->toBe([null, 'Fisika']);
});

it('reports students of submissions that were not migrated', function () {
    migStudentFixture();
    legacyInsert('submission_student_members', [studentRow(1, '1111', ['submission_id' => 11]), studentRow(2, '2222')]);

    $context = studentRun();

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([1])
        ->and(StudentMember::query()->count())->toBe(1);
});

it('archives its source table once, keeps the thesis title there, and counts rows', function () {
    migStudentFixture();
    legacyInsert('submission_student_members', [studentRow(1, '1111'), studentRow(2, '1111')]);

    $context = studentRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    $json = $context->report->toJson();
    expect([$count('submission_student_members'), $count('study_programs')])->toBe([2, 0])
        ->and(DB::table('legacy_records')->where('source_table', 'submission_student_members')->first()->payload ?? null)->toContain('judul_ta')
        ->and($json)->toContain('"mahasiswa"')->toContain('"student_members"');
});

it('cuts a long student name and study program by character and reports the column', function () {
    migStudentFixture();
    legacyInsert('study_programs', [['id' => 8, 'faculty_id' => 1, 'nama' => str_repeat('é', 200)]]);
    legacyInsert('submission_student_members', [studentRow(1, '1111', ['nama_mahasiswa' => str_repeat('é', 200), 'study_program_id' => 8])]);

    $context = studentRun();

    $student = StudentMember::query()->sole();
    $details = array_map(static fn ($finding): string => "{$finding->sourceTable}#{$finding->sourceId} {$finding->detail}", $context->report->findingsOf(FindingCode::InvalidValue));
    expect($student->name)->toBe(str_repeat('é', 191))
        ->and($student->study_program)->toBe(str_repeat('é', 191))
        ->and($details)->toBe(['study_programs#8 study_program dipotong ke 191 karakter', 'submission_student_members#1 name dipotong ke 191 karakter']);
});

it('skips a student whose NIM is longer than the column instead of cutting it', function () {
    migStudentFixture();
    legacyInsert('submission_student_members', [studentRow(1, str_repeat('1', 192)), studentRow(2, '2222')]);

    $context = studentRun();

    $details = array_map(static fn ($finding): string => $finding->detail, $context->report->findingsOf(FindingCode::InvalidValue));
    expect(StudentMember::query()->pluck('student_id')->all())->toBe(['2222'])
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([1])
        ->and($details)->toBe(['nim melebihi panjang kolom']);
});
