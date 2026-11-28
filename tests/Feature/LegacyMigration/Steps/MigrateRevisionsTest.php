<?php

use App\Actions\FormSubmission\ResubmitFormSubmission;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateRevisions;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\UserProfile;
use App\States\Submission\Approved;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Resubmitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** @param array<string, scalar|null> $overrides */
function revisionsNote(int $id, int $seat, array $overrides = []): array
{
    return array_merge(['id' => $id, 'reviewer_submission_revision_id' => $seat, 'submission_revision_status_id' => 1, 'keterangan' => ' Perbaiki metode ',
        'is_submitted' => 1, 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-02 00:00:00'], $overrides);
}

/**
 * Baris v1 disisipkan pemanggil lebih dulu; koneksi legacy hanya-baca begitu langkah membacanya.
 */
function revisionsRun(): object
{
    $ids = app(IdMap::class);
    $reviewer = Reviewer::factory()->create();
    $run = (object) ['reviewer' => $reviewer, 'profile' => UserProfile::factory()->create(), 'parents' => []];
    foreach ([1 => NeedsRevision::class, 2 => Resubmitted::class, 3 => Approved::class] as $seat => $status) {
        $parent = FormSubmission::factory()->create(['status' => $status, 'is_submitted' => true, 'legacy_id' => 100 + $seat]);
        $seatId = DB::table('submission_reviewers')->insertGetId(['form_submission_id' => $parent->id, 'reviewer_id' => $reviewer->id, 'evaluation_status' => 'completed', 'status' => 'active']);
        $ids->record('reviewer_submission_revisions', $seat, 'submission_reviewers', $seatId);
        $run->parents[$seat] = $parent;
    }
    $ids->record('user_profiles', 5, 'user_profiles', $run->profile->id);
    $run->context = legacyContext();
    (new MigrateRevisions)->run($run->context);

    return $run;
}

function revisionsSummary(int $revisionId): object
{
    return DB::table('review_summaries')->where('id', app(IdMap::class)->require('submission_revisions', $revisionId, 'review_summaries'))->sole();
}

beforeEach(function () {
    legacyFixture('submission_revisions', 'submission_revision_statuses', 'revision_fixes');
    legacyInsert('submission_revision_statuses', [['id' => 1, 'nama' => 'Revisi ke-1'], ['id' => 2, 'nama' => 'Revisi ke-2']]);
});

it('opens notes of submissions under revision and resolves the rest', function () {
    legacyInsert('submission_revisions', [revisionsNote(1, 1), revisionsNote(2, 2), revisionsNote(3, 3)]);

    $run = revisionsRun();

    $note = revisionsSummary(1);
    expect([revisionsSummary(1)->status, revisionsSummary(2)->status, revisionsSummary(3)->status])->toBe(['open', 'open', 'resolved'])
        ->and([$note->summary_notes, $note->reviewer_id, $note->author_reviewer_id, $note->form_submission_id])->toBe(['Perbaiki metode', $run->reviewer->id, $run->reviewer->id, $run->parents[1]->id])
        ->and([$note->created_at, $note->updated_at])->toBe(['2024-01-01 08:00:00', '2024-01-02 08:00:00']);
});

it('attaches the reviewer file to the note', function () {
    putLegacy('private/submission_revisions/catatan.pdf', '%PDF-1.4');
    legacyInsert('submission_revisions', [revisionsNote(1, 1, ['file_path' => 'private/submission_revisions/catatan.pdf'])]);

    revisionsRun();

    $path = DB::table('review_summary_attachments')->where('review_summary_id', revisionsSummary(1)->id)->value('file_path');
    expect($path)->toBe('legacy/submission_revisions/catatan.pdf')
        ->and(Storage::disk('local')->exists('legacy/submission_revisions/catatan.pdf'))->toBeTrue();
});

it('keeps a note whose file is missing, without the attachment', function () {
    legacyInsert('submission_revisions', [revisionsNote(1, 1, ['file_path' => 'private/submission_revisions/hilang.pdf'])]);

    $run = revisionsRun();

    expect(DB::table('review_summary_attachments')->count())->toBe(0)
        ->and(revisionsSummary(1)->summary_notes)->toBe('Perbaiki metode')
        ->and(ids($run->context->report, FindingCode::MissingFile))->toBe([1]);
});

it('skips draft and empty notes and reports them', function () {
    legacyInsert('submission_revisions', [
        revisionsNote(1, 1), revisionsNote(4, 1, ['is_submitted' => 0]),
        revisionsNote(5, 1, ['submission_revision_status_id' => null, 'keterangan' => null, 'file_path' => null]),
    ]);

    $run = revisionsRun();

    expect(DB::table('review_summaries')->count())->toBe(1)
        ->and(ids($run->context->report, FindingCode::UnsentDraft))->toBe([4])
        ->and(ids($run->context->report, FindingCode::EmptyRow))->toBe([5]);
});

it('writes a placeholder for a sent note without text', function () {
    legacyInsert('submission_revisions', [revisionsNote(1, 1, ['keterangan' => '  '])]);

    revisionsRun();

    expect(revisionsSummary(1)->summary_notes)->toBe('Catatan revisi dari SIMPAS v1 tanpa teks.');
});

it('threads the revised proposal under the note as the proposer', function () {
    putLegacy('private/revision_fixes/perbaikan.pdf', '%PDF-1.4');
    legacyInsert('submission_revisions', [revisionsNote(1, 1)]);
    legacyInsert('revision_fixes', [[
        'id' => 1, 'submission_revision_id' => 1, 'user_profile_id' => 5, 'file_path_after' => 'private/revision_fixes/perbaikan.pdf',
        'is_submitted' => 1, 'created_at' => '2024-01-05 00:00:00', 'updated_at' => '2024-01-05 00:00:00',
    ]]);

    $run = revisionsRun();

    $comment = DB::table('review_comments')->sole();
    $audit = DB::table('activity_log')->where('description', ResubmitFormSubmission::AUDIT_DESCRIPTION)->sole();
    expect([$comment->review_summary_id, $comment->user_id, $comment->reviewer_id, $comment->parent_comment_id])->toBe([revisionsSummary(1)->id, $run->profile->user_id, null, null])
        ->and($comment->comment_text)->toBe('Perbaikan proposal diunggah di SIMPAS v1.')
        ->and($comment->created_at)->toBe('2024-01-05 08:00:00')
        ->and(DB::table('review_comment_attachments')->where('review_comment_id', $comment->id)->value('file_path'))->toBe('legacy/revision_fixes/perbaikan.pdf')
        ->and([$audit->subject_id, $audit->causer_id, $audit->created_at])->toBe([$run->parents[1]->id, $run->profile->user_id, '2024-01-05 08:00:00'])
        ->and($run->context->ids->require('revision_fixes', 1, 'review_comments'))->toBe($comment->id);
});

it('threads a fix that points at an empty note under the latest migrated note', function () {
    legacyInsert('submission_revisions', [
        revisionsNote(1, 1), revisionsNote(6, 1, ['created_at' => '2024-02-01 00:00:00']),
        revisionsNote(5, 1, ['submission_revision_status_id' => null, 'keterangan' => null, 'created_at' => '2024-03-01 00:00:00']),
    ]);
    legacyInsert('revision_fixes', [['id' => 2, 'submission_revision_id' => 5, 'user_profile_id' => 5, 'is_submitted' => 1, 'created_at' => '2024-03-05 00:00:00']]);

    revisionsRun();

    expect(DB::table('review_comments')->value('review_summary_id'))->toBe(revisionsSummary(6)->id);
});

it('archives its source tables once and counts rows', function () {
    legacyInsert('submission_revisions', [revisionsNote(1, 1)]);
    legacyInsert('revision_fixes', [['id' => 1, 'submission_revision_id' => 1, 'user_profile_id' => 5, 'is_submitted' => 1]]);

    $run = revisionsRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('submission_revisions'), $count('submission_revision_statuses'), $count('revision_fixes')])->toBe([1, 2, 1])
        ->and($run->context->report->toJson())->toContain('"revisi"')->toContain('"review_summaries"')->toContain('"review_comments"');
});
