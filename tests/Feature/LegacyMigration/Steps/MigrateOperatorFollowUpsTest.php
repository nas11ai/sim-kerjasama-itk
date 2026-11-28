<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateOperatorFollowUps;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\SubmissionPeriod;
use App\Models\UserProfile;
use Illuminate\Support\Facades\DB;

function followUpsRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateOperatorFollowUps)->run($context);

    return $context;
}

function followUpsParent(string $status, int $legacyId, string $lastDate): FormSubmission
{
    $period = SubmissionPeriod::factory()->create();
    DB::table('submission_dates')->insert(['submission_period_id' => $period->id, 'type' => 'submit', 'cycle' => null, 'datetime' => $lastDate]);

    return FormSubmission::factory()->create(['status' => $status, 'is_submitted' => true, 'legacy_id' => $legacyId, 'submission_period_id' => $period->id]);
}

function followUpsSeat(FormSubmission $submission, Reviewer $reviewer, string $source, int $legacyId): int
{
    $seat = DB::table('submission_reviewers')->insertGetId(['form_submission_id' => $submission->id, 'reviewer_id' => $reviewer->id, 'evaluation_status' => 'pending', 'status' => 'active']);
    app(IdMap::class)->record($source, $legacyId, 'submission_reviewers', $seat);

    return $seat;
}

/** @return list<string> */
function followUpsDetails(MigrationContext $context): array
{
    return array_map(static fn ($finding): string => "{$finding->sourceTable}#{$finding->sourceId} {$finding->detail}", $context->report->findingsOf(FindingCode::OperatorFollowUp));
}

it('lists hanging and running reviews for the operator', function () {
    followUpsParent('submitted', 10, '2024-03-01 00:00:00');
    $running = followUpsParent('under_review', 11, now()->addMonth()->toDateTimeString());
    followUpsParent('approved', 12, '2024-03-01 00:00:00');
    $done = followUpsSeat($running, Reviewer::factory()->create(), 'reviewer_submission_revisions', 1);
    $late = followUpsSeat($running, Reviewer::factory()->create(), 'reviewer_submission_revisions', 2);
    $round = DB::table('review_rounds')->insertGetId(['form_submission_id' => $running->id, 'number' => 1, 'kind' => 'assessment']);
    DB::table('review_round_participants')->insert([
        ['review_round_id' => $round, 'submission_reviewer_id' => $done, 'kind' => 'assessment', 'finished_at' => now()],
        ['review_round_id' => $round, 'submission_reviewer_id' => $late, 'kind' => 'assessment', 'finished_at' => null],
    ]);

    $context = followUpsRun();

    expect(followUpsDetails($context))->toBe([
        'submissions#10 submitted, periode tertutup, belum ada penilai',
        'submissions#11 under_review, periode aktif, putaran 1 penilaian berjalan (1 dari 2 selesai)',
    ]);
});

it('lists reviewers who are members of the submission they reviewed', function () {
    $submission = followUpsParent('approved', 10, '2024-03-01 00:00:00');
    $member = UserProfile::factory()->create();
    $invited = UserProfile::factory()->create();
    DB::table('research_members')->insert([
        ['form_submission_id' => $submission->id, 'user_profile_id' => $member->id, 'role' => 'member', 'status' => 'active'],
        ['form_submission_id' => $submission->id, 'user_profile_id' => $invited->id, 'role' => 'member', 'status' => 'inactive'],
    ]);
    $report = FormSubmission::factory()->create(['parent_submission_id' => $submission->id, 'status' => 'submitted', 'is_submitted' => true]);
    followUpsSeat($submission, Reviewer::factory()->create(['user_id' => $submission->submitted_by]), 'reviewer_submission_revisions', 5);
    followUpsSeat($submission, Reviewer::factory()->create(['user_id' => $member->user_id]), 'reviewer_submission_revisions', 6);
    followUpsSeat($submission, Reviewer::factory()->create(['user_id' => $invited->user_id]), 'reviewer_submission_revisions', 8);
    followUpsSeat($report, Reviewer::factory()->create(['user_id' => $member->user_id]), 'submission_monevs', 7);

    $context = followUpsRun();

    expect(followUpsDetails($context))->toBe([
        'reviewer_submission_revisions#5 reviewer juga anggota pengajuan (BR-REV-02)',
        'reviewer_submission_revisions#6 reviewer juga anggota pengajuan (BR-REV-02)',
        'submission_monevs#7 reviewer juga anggota pengajuan (BR-REV-02)',
    ]);
});
