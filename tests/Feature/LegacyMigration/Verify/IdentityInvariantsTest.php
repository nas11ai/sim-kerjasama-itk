<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Verify\Invariants\IdentityInvariants;
use App\Models\FormSubmission;
use App\Models\User;
use App\Models\UserProfile;
use App\States\Submission\Approved;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Rejected;
use App\States\Submission\Submitted;
use Illuminate\Support\Facades\DB;

/**
 * Pengguna hasil migrasi dari users v1 #$legacyId dengan profilnya.
 *
 * @param  array<string, mixed>  $user
 */
function identityInvariantsUser(int $legacyId, array $user = [], string $profile = 'active'): User
{
    $created = User::factory()->create($user);
    UserProfile::factory()->create(['user_id' => $created->id, 'verification_status' => $profile]);
    app(IdMap::class)->record('users', $legacyId, 'users', $created->id);

    return $created;
}

it('flags an active migrated user without a verified profile', function () {
    identityInvariantsUser(1);
    $pending = identityInvariantsUser(2, profile: 'pending');
    $unverified = identityInvariantsUser(3, ['email_verified_at' => null]);
    identityInvariantsUser(4, ['email_verified_at' => null], 'pending');
    identityInvariantsUser(5, ['is_active' => false], 'pending');
    $native = User::factory()->create(['email_verified_at' => null]);
    UserProfile::factory()->pending()->create(['user_id' => $native->id]);
    $migrate = new MigrationReport;
    $migrate->add(new Finding('pengguna', FindingCode::UnverifiedRegistration, 'users', 4, 'pendaftar'));

    $report = legacyVerify(app(IdentityInvariants::class), $migrate->toJson());

    expect(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "users#{$pending->id}: BR-IAM-04: profil pending pada akun aktif (desain §5 butir 4)",
        "users#{$unverified->id}: BR-IAM-04: email_verified_at kosong pada akun aktif (desain §5 butir 4)",
    ]);
});

it('flags running submissions of inactive proposers and accepts decided ones', function () {
    $inactive = User::factory()->create(['is_active' => false]);
    // BR-IAM-19 menolak delete(), jadi deleted_at ditulis langsung.
    $deleted = User::factory()->create();
    DB::table('users')->where('id', $deleted->id)->update(['deleted_at' => now()]);
    $running = FormSubmission::factory()->create(['legacy_id' => 80, 'submitted_by' => $inactive->id, 'status' => NeedsRevision::class, 'is_submitted' => true]);
    $decided = FormSubmission::factory()->create(['legacy_id' => 81, 'submitted_by' => $inactive->id, 'status' => Approved::class, 'is_submitted' => true]);
    $gone = FormSubmission::factory()->create(['legacy_id' => 82, 'submitted_by' => $deleted->id, 'status' => Submitted::class, 'is_submitted' => true]);
    $rejected = FormSubmission::factory()->create(['legacy_id' => 83, 'submitted_by' => $deleted->id, 'status' => Rejected::class, 'is_submitted' => true]);
    FormSubmission::factory()->create(['submitted_by' => $inactive->id, 'status' => Submitted::class, 'is_submitted' => true]);

    $report = legacyVerify(app(IdentityInvariants::class));

    expect(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "form_submissions#{$running->id}: BR-IAM-10: pengusul users#{$inactive->id} nonaktif pada pengajuan needs_revision",
        "form_submissions#{$gone->id}: BR-IAM-10: pengusul users#{$deleted->id} terhapus pada pengajuan submitted",
    ])->and(verifyLines($report, FindingCode::AcceptedException))->toBe([
        "form_submissions#{$decided->id}: BR-IAM-10: pengusul users#{$inactive->id} nonaktif pada pengajuan approved yang sudah diputus",
        "form_submissions#{$rejected->id}: BR-IAM-10: pengusul users#{$deleted->id} terhapus pada pengajuan rejected yang sudah diputus",
    ]);
});
