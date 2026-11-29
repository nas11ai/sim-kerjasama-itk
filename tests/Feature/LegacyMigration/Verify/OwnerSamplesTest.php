<?php

use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Verify\OwnerSamples;
use App\Models\FormPhaseDetail;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\ReviewSummary;
use App\Models\Scheme;
use App\Models\SubmissionType;
use App\States\Submission\Approved;
use App\States\Submission\Rejected;
use Illuminate\Support\Facades\DB;

function ownerSamplesSubmission(int $legacyId, string $type, string $status = Approved::class): FormSubmission
{
    $scheme = Scheme::factory()->create(['submission_type_id' => SubmissionType::query()->firstOrCreate(['name' => $type], ['is_active' => true])->id]);

    return FormSubmission::factory()->create(['legacy_id' => $legacyId, 'status' => $status, 'is_submitted' => true, 'scheme_id' => $scheme->id]);
}

/**
 * @return list<string>
 */
function ownerSamplesLines(): array
{
    return verifyLines(legacyVerify(app(OwnerSamples::class)), FindingCode::OwnerSample);
}

it('picks one sample per type and status', function () {
    ownerSamplesSubmission(12, 'Penelitian');
    $smallest = ownerSamplesSubmission(5, 'Penelitian');
    $rejected = ownerSamplesSubmission(7, 'Penelitian', Rejected::class);
    $service = ownerSamplesSubmission(9, 'Pengabdian');
    FormSubmission::factory()->create(['status' => Approved::class, 'is_submitted' => true]);
    FormSubmission::factory()->create(['parent_submission_id' => $smallest->id, 'submitted_by' => $smallest->submitted_by]);

    expect(ownerSamplesLines())->toBe([
        "form_submissions#{$smallest->id}: jenis Penelitian, approved, v1 #5",
        "form_submissions#{$rejected->id}: jenis Penelitian, rejected, v1 #7",
        "form_submissions#{$service->id}: jenis Pengabdian, approved, v1 #9",
    ]);
});

it('adds a sample with outputs, a monev II report and a review summary', function () {
    $first = ownerSamplesSubmission(5, 'Penelitian');
    $output = ownerSamplesSubmission(12, 'Penelitian');
    ownerSamplesSubmission(13, 'Penelitian');
    $monev = ownerSamplesSubmission(14, 'Penelitian');
    $summary = ownerSamplesSubmission(16, 'Penelitian');
    foreach ([$first, $output] as $owner) {
        DB::table('research_outputs')->insert([
            'form_submission_id' => $owner->id, 'output_type' => 'article', 'metadata' => '{}', 'created_by' => $owner->submitted_by,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    FormSubmission::factory()->create(['parent_submission_id' => $first->id, 'submitted_by' => $first->submitted_by, 'form_phase_detail_id' => FormPhaseDetail::factory()->create(['deadline_cycle' => 1])->id]);
    FormSubmission::factory()->create(['parent_submission_id' => $monev->id, 'submitted_by' => $monev->submitted_by, 'form_phase_detail_id' => FormPhaseDetail::factory()->create(['deadline_cycle' => 2])->id]);
    ReviewSummary::create(['form_submission_id' => $summary->id, 'reviewer_id' => Reviewer::factory()->create()->id, 'status' => 'resolved', 'summary_notes' => 'Catatan']);

    expect(ownerSamplesLines())->toBe([
        "form_submissions#{$first->id}: jenis Penelitian, approved, v1 #5",
        "form_submissions#{$output->id}: jenis Penelitian, approved, v1 #12 (punya luaran)",
        "form_submissions#{$monev->id}: jenis Penelitian, approved, v1 #14 (punya laporan Monev II)",
        "form_submissions#{$summary->id}: jenis Penelitian, approved, v1 #16 (punya catatan revisi)",
    ]);
});

it('lists at most 25 samples', function () {
    foreach (range(1, 27) as $n) {
        ownerSamplesSubmission($n, sprintf('Jenis %02d', $n));
    }

    $lines = ownerSamplesLines();

    expect($lines)->toHaveCount(25)
        ->and($lines[24])->toEndWith('jenis Jenis 25, approved, v1 #25');
});

it('keeps a slot for each extra sample when the pairs alone fill the list', function () {
    $submissions = [];
    foreach (range(1, 27) as $n) {
        $submissions[$n] = ownerSamplesSubmission($n, sprintf('Jenis %02d', $n));
    }
    DB::table('research_outputs')->insert([
        'form_submission_id' => $submissions[27]->id, 'output_type' => 'article', 'metadata' => '{}', 'created_by' => $submissions[27]->submitted_by,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $lines = ownerSamplesLines();

    expect($lines)->toHaveCount(25)
        ->and($lines[23])->toEndWith('jenis Jenis 24, approved, v1 #24')
        ->and($lines[24])->toEndWith('jenis Jenis 27, approved, v1 #27 (punya luaran)');
});
