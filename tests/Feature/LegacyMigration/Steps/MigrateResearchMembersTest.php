<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateResearchMembers;
use App\Models\FormSubmission;
use App\Models\ResearchMember;
use App\Models\UserProfile;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan v1 #10 (pengusul profil v1 #1) sudah di v2; anggota v1 #2..#6 punya profil v2.
 *
 * @return array{submission: FormSubmission, profiles: array<int, UserProfile>}
 */
function migMemberFixture(): array
{
    legacyFixture('submissions', 'submission_members', 'submission_member_statuses');
    legacyInsert('submission_member_statuses', [
        ['id' => 1, 'nama' => 'Ketua'], ['id' => 2, 'nama' => 'Disetujui'], ['id' => 3, 'nama' => 'Menunggu Persetujuan'],
        ['id' => 4, 'nama' => 'Ditolak'], ['id' => 5, 'nama' => ' Anggota '], ['id' => 6, 'nama' => 'Aneh'],
    ]);
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 1]]);
    $submission = FormSubmission::factory()->create();
    $ids = app(IdMap::class);
    $ids->record('submissions', 10, 'form_submissions', $submission->id);
    $profiles = [];
    foreach ([1, 2, 3, 4, 5, 6] as $v1) {
        $profiles[$v1] = UserProfile::factory()->create();
        $ids->record('user_profiles', $v1, 'user_profiles', $profiles[$v1]->id);
    }

    return ['submission' => $submission, 'profiles' => $profiles];
}

/** @param  array<string, scalar|null>  $overrides */
function migMemberRow(int $id, int $profile, int $status, array $overrides = []): array
{
    return array_merge(['id' => $id, 'submission_id' => 10, 'user_profile_id' => $profile, 'submission_member_status_id' => $status,
        'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00'], $overrides);
}

function memberRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateResearchMembers)->run($context);

    return $context;
}

it('skips the proposer row and maps member statuses', function () {
    ['submission' => $submission, 'profiles' => $profiles] = migMemberFixture();
    legacyInsert('submission_members', [
        migMemberRow(1, 1, 1), migMemberRow(2, 2, 2), migMemberRow(3, 3, 3), migMemberRow(4, 4, 4), migMemberRow(5, 5, 5),
    ]);

    $context = memberRun();

    $rows = ResearchMember::query()->where('form_submission_id', $submission->id)->orderBy('user_profile_id')->get();
    expect($rows->pluck('user_profile_id')->all())->toBe([$profiles[2]->id, $profiles[3]->id, $profiles[4]->id, $profiles[5]->id])
        ->and($rows->pluck('status')->all())->toBe(['active', 'inactive', 'inactive', 'active'])
        ->and($rows->pluck('role')->unique()->all())->toBe([ResearchMember::ROLE_MEMBER])
        ->and($rows->first()?->created_at?->format('Y-m-d H:i:s'))->toBe('2024-02-01 11:00:00')
        ->and($context->report->findings())->toBe([]);
});

it('[BR-SM-07] gives no access to a member who has not accepted', function () {
    ['submission' => $submission, 'profiles' => $profiles] = migMemberFixture();
    legacyInsert('submission_members', [migMemberRow(2, 2, 2), migMemberRow(3, 3, 3), migMemberRow(4, 4, 4)]);

    memberRun();

    expect($submission->isAccessibleBy($profiles[2]->user))->toBeTrue()
        ->and($submission->isAccessibleBy($profiles[3]->user))->toBeFalse()
        ->and($submission->isAccessibleBy($profiles[4]->user))->toBeFalse();
});

it('merges duplicate members, keeping the active one', function () {
    ['submission' => $submission, 'profiles' => $profiles] = migMemberFixture();
    legacyInsert('submission_members', [migMemberRow(1, 2, 3), migMemberRow(2, 2, 2), migMemberRow(3, 3, 2), migMemberRow(4, 3, 2)]);

    $context = memberRun();

    $rows = ResearchMember::query()->where('form_submission_id', $submission->id)->orderBy('user_profile_id')->get();
    expect($rows->pluck('status')->all())->toBe(['active', 'active'])
        ->and(ids($context->report, FindingCode::DuplicateRow))->toBe([1, 4])
        ->and($rows->pluck('user_profile_id')->all())->toBe([$profiles[2]->id, $profiles[3]->id]);
});

it('reports members of submissions that were not migrated', function () {
    migMemberFixture();
    legacyInsert('submission_members', [
        migMemberRow(1, 2, 2, ['submission_id' => 11]), migMemberRow(2, 99, 2), migMemberRow(3, 3, 2),
    ]);

    $context = memberRun();

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([1, 2])
        ->and(ResearchMember::query()->count())->toBe(1);
});

it('reports and skips an unknown member status', function () {
    migMemberFixture();
    legacyInsert('submission_members', [migMemberRow(1, 2, 6), migMemberRow(2, 3, 1), migMemberRow(3, 4, 2)]);

    $context = memberRun();

    expect(ids($context->report, FindingCode::UnknownStatus))->toBe([1, 2])
        ->and(ResearchMember::query()->count())->toBe(1);
});

it('archives its source tables once and counts rows including the proposer pair', function () {
    migMemberFixture();
    legacyInsert('submission_members', [migMemberRow(1, 1, 1), migMemberRow(2, 2, 2), migMemberRow(3, 3, 3)]);

    $context = memberRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    $json = $context->report->toJson();
    expect([$count('submission_members'), $count('submission_member_statuses'), $count('study_programs')])->toBe([3, 6, 0])
        ->and($json)->toContain('"anggota"')->toContain('"research_members"')->toContain('"form_submissions.submitted_by"');
});

it('treats the proposer fixed by the rule file as the proposer', function () {
    ['submission' => $submission, 'profiles' => $profiles] = migMemberFixture();
    // Aturan pemilik: pengusul pengajuan #10 sebenarnya profil #2 (nilai benar ada di jumlah_lab untuk test ini).
    DB::connection('legacy')->table('submissions')->where('id', 10)->update(['jumlah_lab' => '2']);
    legacyInsert('submission_members', [migMemberRow(1, 1, 2), migMemberRow(2, 2, 1)]);
    $rules = RuleBook::fromArray(['skip' => [], 'fix' => ['submissions' => [10 => ['user_profile_id' => ['from' => 'jumlah_lab']]]]]);

    $context = legacyContext(rules: $rules);
    (new MigrateResearchMembers)->run($context);

    expect(ResearchMember::query()->where('form_submission_id', $submission->id)->pluck('user_profile_id')->all())->toBe([$profiles[1]->id]);
});
