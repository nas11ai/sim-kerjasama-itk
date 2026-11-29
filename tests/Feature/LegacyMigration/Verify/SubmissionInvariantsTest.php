<?php

use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Verify\Invariants\SubmissionInvariants;
use App\Models\FieldType;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormFieldResponse;
use App\Models\FormSubmission;
use App\Models\Scheme;
use App\Models\SubmissionPeriod;
use App\Models\User;
use App\States\Submission\Approved;
use App\States\Submission\Draft;
use App\States\Submission\Rejected;
use App\States\Submission\Submitted;
use App\States\Submission\UnderReview;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan v1 terkirim pada Form berfield file "Proposal" dan teks "Judul", keduanya wajib.
 *
 * @param  array<string, string>  $answers  label => jawaban
 * @return array{FormSubmission, array<string, FormField>}
 */
function submissionInvariantsSubmission(int $legacyId, array $answers): array
{
    $form = Form::factory()->create();
    $fields = [];
    foreach (['Proposal' => 'file', 'Judul' => 'text'] as $label => $type) {
        $fields[$label] = FormField::create([
            'form_id' => $form->id, 'label' => $label, 'is_required' => true, 'order' => count($fields) + 1,
            'field_type_id' => FieldType::firstOrCreate(['name' => $type])->id,
        ]);
    }
    test()->travel(1)->minutes();
    $submission = FormSubmission::factory()->create(['form_id' => $form->id, 'legacy_id' => $legacyId, 'status' => Submitted::class, 'is_submitted' => true]);
    foreach ($answers as $label => $value) {
        FormFieldResponse::create(['form_submission_id' => $submission->id, 'form_field_id' => $fields[$label]->id, 'value' => $value]);
    }

    return [$submission, $fields];
}

function submissionInvariantsGap(string $table, int $sourceId, string $status = 'missing'): void
{
    DB::table('legacy_files')->insert([
        'source_table' => $table, 'source_id' => $sourceId, 'source_column' => 'file_path', 'source_path' => "private/{$table}/{$sourceId}/f.pdf",
        'target_path' => null, 'target_disk' => 'local', 'status' => $status,
    ]);
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture('submission_additional_files');
});

it('accepts a missing required file when the v1 file was not copied', function () {
    [$own, $ownFields] = submissionInvariantsSubmission(10, ['Judul' => 'Judul']);
    submissionInvariantsGap('submissions', 10);
    [$extra, $extraFields] = submissionInvariantsSubmission(11, ['Judul' => 'Judul']);
    legacyInsert('submission_additional_files', [['id' => 7, 'submission_id' => 11], ['id' => 8, 'submission_id' => 99]]);
    submissionInvariantsGap('submission_additional_files', 7, 'rejected');

    $report = legacyVerify(app(SubmissionInvariants::class));

    expect(verifyLines($report, FindingCode::AcceptedException))->toBe([
        "form_submissions#{$own->id}: BR-SM-02: isian wajib kosong karena file v1 tidak tersalin, form_fields {$ownFields['Proposal']->id}",
        "form_submissions#{$extra->id}: BR-SM-02: isian wajib kosong karena file v1 tidak tersalin, form_fields {$extraFields['Proposal']->id}",
    ])->and(verifyLines($report, FindingCode::InvariantViolation))->toBe([]);
});

it('flags a missing required text answer', function () {
    [$text, $textFields] = submissionInvariantsSubmission(12, ['Proposal' => 'legacy/p.pdf']);
    submissionInvariantsGap('submissions', 12);
    [$copied, $copiedFields] = submissionInvariantsSubmission(13, ['Judul' => 'Judul']);
    submissionInvariantsGap('submissions', 13, 'copied');
    [$draft] = submissionInvariantsSubmission(14, []);
    $draft->forceFill(['is_submitted' => false, 'status' => Draft::class])->save();

    $report = legacyVerify(app(SubmissionInvariants::class));

    expect(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "form_submissions#{$text->id}: BR-SM-02: isian wajib kosong pada pengajuan terkirim, form_fields {$textFields['Judul']->id}",
        "form_submissions#{$copied->id}: BR-SM-02: isian wajib kosong pada pengajuan terkirim, form_fields {$copiedFields['Proposal']->id}",
    ])->and(verifyLines($report, FindingCode::AcceptedException))->toBe([]);
});

it('flags monev under a parent that is not approved', function () {
    $running = FormSubmission::factory()->create(['legacy_id' => 20, 'status' => UnderReview::class, 'is_submitted' => true]);
    $approved = FormSubmission::factory()->create(['legacy_id' => 21, 'status' => Approved::class, 'is_submitted' => true]);
    $native = FormSubmission::factory()->create(['status' => UnderReview::class, 'is_submitted' => true]);
    $flagged = FormSubmission::factory()->create(['parent_submission_id' => $running->id, 'submitted_by' => $running->submitted_by]);
    FormSubmission::factory()->create(['parent_submission_id' => $approved->id, 'submitted_by' => $approved->submitted_by]);
    FormSubmission::factory()->create(['parent_submission_id' => $native->id, 'submitted_by' => $native->submitted_by]);

    expect(verifyLines(legacyVerify(app(SubmissionInvariants::class)), FindingCode::InvariantViolation))
        ->toBe(["form_submissions#{$flagged->id}: BR-MON-01: laporan monev di bawah induk berstatus under_review"]);
});

it('accepts v1 duplicate active submissions', function () {
    $user = User::factory()->create();
    $period = SubmissionPeriod::factory()->create();
    [$scheme, $other] = Scheme::factory()->count(2)->create();
    $active = ['submitted_by' => $user->id, 'submission_period_id' => $period->id, 'scheme_id' => $scheme->id, 'status' => Submitted::class, 'is_submitted' => true];
    $first = FormSubmission::factory()->create(['legacy_id' => 30] + $active);
    $second = FormSubmission::factory()->create(['legacy_id' => 31, 'status' => UnderReview::class] + $active);
    FormSubmission::factory()->create(['legacy_id' => 32, 'status' => Rejected::class] + $active);
    FormSubmission::factory()->create(['legacy_id' => 33, 'scheme_id' => $other->id] + $active);
    FormSubmission::factory()->create(['legacy_id' => 34, 'is_submitted' => false, 'status' => Draft::class] + $active);

    expect(verifyLines(legacyVerify(app(SubmissionInvariants::class)), FindingCode::AcceptedException))->toBe([
        "form_submissions#{$first->id}: BR-SM-01: pengajuan aktif ganda v1 per pengusul, periode, skema (desain §5 butir 7)",
        "form_submissions#{$second->id}: BR-SM-01: pengajuan aktif ganda v1 per pengusul, periode, skema (desain §5 butir 7)",
    ]);
});
