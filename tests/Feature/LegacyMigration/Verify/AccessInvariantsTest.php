<?php

use App\LegacyMigration\Verify\Invariants\AccessInvariants;
use App\Models\FormSubmission;
use App\Models\ResearchMember;
use App\Models\Reviewer;
use App\Models\SubmissionReviewer;
use App\Models\UserProfile;
use App\States\Submission\Approved;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan v1 dengan satu anggota aktif dan satu anggota nonaktif.
 *
 * @return array{FormSubmission, UserProfile, UserProfile}
 */
function accessInvariantsSubmission(int $legacyId): array
{
    $submission = FormSubmission::factory()->create(['legacy_id' => $legacyId, 'status' => Approved::class, 'is_submitted' => true]);
    UserProfile::factory()->create(['user_id' => $submission->submitted_by]);
    [$active, $inactive] = UserProfile::factory()->count(2)->create();
    ResearchMember::factory()->create(['form_submission_id' => $submission->id, 'user_profile_id' => $active->id]);
    ResearchMember::factory()->create(['form_submission_id' => $submission->id, 'user_profile_id' => $inactive->id, 'status' => 'inactive']);

    return [$submission, $active, $inactive];
}

function accessInvariantsSeat(FormSubmission $submission, UserProfile $profile, string $status): void
{
    SubmissionReviewer::create([
        'form_submission_id' => $submission->id, 'reviewer_id' => Reviewer::factory()->create(['user_id' => $profile->user_id])->id,
        'evaluation_status' => 'pending', 'status' => $status,
    ]);
}

function accessInvariantsQueries(): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    legacyVerify(app(AccessInvariants::class));
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

it('lets proposer and active members in and keeps inactive members out', function () {
    [$submission, , $inactive] = accessInvariantsSubmission(60);
    $reviewing = UserProfile::factory()->create();
    ResearchMember::factory()->create(['form_submission_id' => $submission->id, 'user_profile_id' => $reviewing->id, 'status' => 'inactive']);
    accessInvariantsSeat($submission, $reviewing, 'active');
    // Kursi yang sudah diganti tidak membuka pengajuan: anggota nonaktif ini tetap harus tertolak.
    accessInvariantsSeat($submission, $inactive, 'replaced');

    expect(legacyVerify(app(AccessInvariants::class))->findings())->toBe([]);
});

it('treats a user with another active member row as an active member', function () {
    [$submission, , $inactive] = accessInvariantsSubmission(61);
    $second = UserProfile::factory()->create(['user_id' => $inactive->user_id]);
    ResearchMember::factory()->create(['form_submission_id' => $submission->id, 'user_profile_id' => $second->id]);

    expect(legacyVerify(app(AccessInvariants::class))->findings())->toBe([]);
});

it('keeps the query count per submission constant', function () {
    accessInvariantsSubmission(62);
    $one = accessInvariantsQueries();
    accessInvariantsSubmission(63);
    accessInvariantsSubmission(64);
    $three = accessInvariantsQueries();

    expect(legacyVerify(app(AccessInvariants::class))->findings())->toBe([])
        ->and($three - $one)->toBeLessThanOrEqual(2 * 4);
});
