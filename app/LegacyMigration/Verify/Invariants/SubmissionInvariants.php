<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Verify\FileGaps;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use App\Models\FieldType;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\States\Submission\Approved;
use App\States\Submission\Rejected;
use App\States\Submission\Withdrawn;
use App\Support\RequiredFieldGuard;
use Illuminate\Support\Facades\DB;

/**
 * Isian wajib pengajuan terkirim, monev hanya di bawah induk Approved, dan pengajuan aktif ganda v1.
 */
final class SubmissionInvariants implements VerifyCheck
{
    public const NAME = 'invarian-pengajuan';

    private const DUPLICATE = 'BR-SM-01: pengajuan aktif ganda v1 per pengusul, periode, skema (desain §5 butir 7)';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $findings = new InvariantFindings($c, self::NAME);
        $this->requiredFields($findings, new FileGaps($c->source));
        $this->monevParents($findings);
        $this->duplicates($findings);
    }

    /**
     * BR-SM-02, BR-FE-11 — pengajuan dan laporan anak terkirim tidak boleh punya isian wajib kosong.
     */
    private function requiredFields(InvariantFindings $findings, FileGaps $gaps): void
    {
        $fileType = FieldType::query()->where('name', 'file')->first()?->id;
        $submissions = MigratedScope::all()->where('is_submitted', true)->with(['form', 'parent:id,legacy_id']);
        foreach ($submissions->lazyById(MigratedScope::CHUNK) as $submission) {
            $this->checkRequired($findings, $gaps, $submission, $fileType);
        }
    }

    private function checkRequired(InvariantFindings $findings, FileGaps $gaps, FormSubmission $submission, ?int $fileType): void
    {
        $missing = RequiredFieldGuard::missingFields($submission);
        if ($missing->isEmpty()) {
            return;
        }
        $fields = 'form_fields '.$missing->pluck('id')->implode(', ');
        $onlyFiles = $missing->every(static fn (FormField $field): bool => $field->field_type_id === $fileType);
        $legacyId = $submission->legacy_id ?? $submission->parent?->legacy_id;
        if ($onlyFiles && $legacyId !== null && $gaps->forSubmission($legacyId)) {
            $findings->accepted('form_submissions', $submission->id, "BR-SM-02: isian wajib kosong karena file v1 tidak tersalin, {$fields}");

            return;
        }
        $findings->violation('form_submissions', $submission->id, "BR-SM-02: isian wajib kosong pada pengajuan terkirim, {$fields}");
    }

    /**
     * BR-MON-01 — laporan monev hanya ada di bawah pengajuan utama yang Approved.
     */
    private function monevParents(InvariantFindings $findings): void
    {
        foreach (MigratedScope::children()->with('parent:id,status')->lazyById(MigratedScope::CHUNK) as $child) {
            $parent = $child->parent;
            if ($parent === null || $parent->status instanceof Approved) {
                continue;
            }
            $status = MigratedScope::statusOf($parent);
            $findings->violation('form_submissions', $child->id, "BR-MON-01: laporan monev di bawah induk berstatus {$status}");
        }
    }

    /**
     * BR-SM-01 — syarat sama dengan index one_active_submission_per_period_scheme; ganda v1 masuk apa adanya.
     */
    private function duplicates(InvariantFindings $findings): void
    {
        $groups = [];
        $rows = DB::table('form_submissions')->whereNotNull('legacy_id')->whereNull('parent_submission_id')->where('is_submitted', true)
            ->whereNotIn('status', [Rejected::$name, Withdrawn::$name])->whereNotNull('submission_period_id')->whereNotNull('scheme_id')
            ->orderBy('id')->get(['id', 'submitted_by', 'submission_period_id', 'scheme_id']);
        foreach ($rows as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $groups["{$row->int('submitted_by')}:{$row->int('submission_period_id')}:{$row->int('scheme_id')}"][] = $row->id();
        }
        $duplicated = [];
        foreach ($groups as $ids) {
            if (count($ids) > 1) {
                array_push($duplicated, ...$ids);
            }
        }
        sort($duplicated);
        foreach ($duplicated as $id) {
            $findings->accepted('form_submissions', $id, self::DUPLICATE);
        }
    }
}
