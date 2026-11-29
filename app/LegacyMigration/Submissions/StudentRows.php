<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Steps\MigrateStudentMembers;
use Carbon\CarbonImmutable;

/**
 * Satu baris student_members dari satu mahasiswa v1 (langkah mahasiswa). Nama dan prodi yang lebih panjang dari kolom
 * dipotong; NIM adalah pengenal, jadi NIM yang terlalu panjang membuat barisnya dilewati, tidak dipotong.
 */
final class StudentRows
{
    private const STEP = MigrateStudentMembers::NAME;

    /**
     * @param  array<int, string>  $programs  id prodi v1 => nama yang sudah muat di kolom
     */
    private function __construct(
        private readonly MigrationContext $context,
        private readonly ColumnText $text,
        private readonly MigratedSubmissions $submissions,
        private readonly array $programs,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $text = new ColumnText($context, self::STEP);
        $programs = [];
        // study_programs sudah diarsip MIG-2: dibaca saja, dengan berkas aturan (B31 d); temuan lewatinya dicatat di sana.
        foreach ($context->source->table('study_programs')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('study_programs', $raw);
            if ($context->rules->skipReason('study_programs', $original->id()) !== null) {
                continue;
            }
            $row = $context->rules->apply($original);
            $programs[$row->id()] = $text->fit($row, 'student_members.study_program', trim($row->string('nama')));
        }

        return new self($context, $text, MigratedSubmissions::load($context), $programs);
    }

    /**
     * @return array{form_submission_id: int, name: string, student_id: string, study_program: string|null, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}|null
     */
    public function of(LegacyRow $original): ?array
    {
        if (RuleSkip::applies($this->context, self::STEP, $original)) {
            return null;
        }
        $row = $this->context->rules->apply($original);
        $submission = $this->submissions->find($row->int('submission_id'));
        if ($submission === null) {
            $this->report($row, FindingCode::OrphanReference, 'pengajuan tidak dimigrasikan, baris dilewati');

            return null;
        }
        $nim = trim($row->string('nim'));
        if (!$this->text->fits('student_members.student_id', $nim)) {
            $this->report($row, FindingCode::InvalidValue, 'nim melebihi panjang kolom');

            return null;
        }

        return [
            'form_submission_id' => $submission, 'name' => $this->text->fit($row, 'student_members.name', trim($row->string('nama_mahasiswa'))),
            'student_id' => $nim, 'study_program' => $this->programs[$row->int('study_program_id')] ?? null,
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    private function report(LegacyRow $row, FindingCode $code, string $detail): void
    {
        $this->context->report->add(new Finding(self::STEP, $code, 'submission_student_members', $row->id(), $detail));
    }
}
