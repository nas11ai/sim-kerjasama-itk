<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\Files\DocumentRule;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Reviews\FixTargets;
use App\LegacyMigration\Reviews\ParentSubmissions;
use App\LegacyMigration\Reviews\ResubmitAudit;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Resubmitted;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Catatan revisi reviewer v1 menjadi catatan review berlampiran, dan unggahan perbaikan pengusul menjadi balasannya di
 * ulir catatan itu beserta entri audit kirim ulang (keputusan builder 8-9). Draf dan baris kosong tidak dipindah.
 */
final class MigrateRevisions implements Step
{
    public const NAME = 'revisi';

    private const EMPTY_NOTE = 'Catatan revisi dari SIMPAS v1 tanpa teks.';

    private const FIX_TEXT = 'Perbaikan proposal diunggah di SIMPAS v1.';

    /** @var array<int, array{submission: int, reviewer: int}> id kursi v2 => */
    private array $seats = [];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        foreach (DB::table('submission_reviewers')->get(['id', 'form_submission_id', 'reviewer_id']) as $raw) {
            $seat = LegacyRow::of('submission_reviewers', $raw);
            $this->seats[$seat->id()] = ['submission' => $seat->int('form_submission_id'), 'reviewer' => $seat->int('reviewer_id')];
        }
        ArchivedRows::read($context, 'submission_revision_statuses');
        $revisions = self::rows($context, 'submission_revisions');
        $parents = ParentSubmissions::load();
        $notes = 0;
        foreach ($revisions as $revision) {
            $notes += $this->note($context, $revision, $parents) ? 1 : 0;
        }

        $targets = FixTargets::of($context, $revisions);
        $fixes = self::rows($context, 'revision_fixes');
        $replies = 0;
        foreach ($fixes as $fix) {
            $replies += $this->fix($context, $fix, $targets) ? 1 : 0;
        }

        $context->report->count(new RowCount(self::NAME, 'submission_revisions', count($revisions), 'review_summaries', $notes));
        $context->report->count(new RowCount(self::NAME, 'revision_fixes', count($fixes), 'review_comments', $replies));
    }

    /**
     * BR-REV-15 — catatan pengajuan yang masih Perlu Revisi atau Dikirim Ulang tetap terbuka, sisanya selesai.
     */
    private function note(MigrationContext $context, LegacyRow $row, ParentSubmissions $parents): bool
    {
        $unsent = self::unsentReason($row);
        if ($unsent !== null) {
            return self::skip($context, $row, $unsent[0], $unsent[1]);
        }
        $seat = $this->seatOf($context, $row);
        if ($seat === null) {
            return self::skip($context, $row, FindingCode::OrphanReference, 'kursi reviewer tidak dimigrasikan, baris dilewati');
        }
        [$summary, $created] = self::writeNote($row, $seat, $parents->find($seat['submission']));
        self::attach($context, $row, 'file_path', ['review_summary_attachments', 'review_summary_id', $summary, $created]);
        $context->ids->record('submission_revisions', $row->id(), 'review_summaries', $summary);

        return true;
    }

    /**
     * @param  array{submission: int, reviewer: int}  $seat
     * @param  array{status: string, created: CarbonImmutable}|null  $parent
     * @return array{int, CarbonImmutable} id catatan dan waktu dibuatnya
     */
    private static function writeNote(LegacyRow $row, array $seat, ?array $parent): array
    {
        $open = in_array($parent['status'] ?? null, [NeedsRevision::$name, Resubmitted::$name], true);
        $created = $row->utcDateTime('created_at') ?? $parent['created'] ?? CarbonImmutable::now();
        $text = trim($row->nullableString('keterangan') ?? '');
        $summary = DB::table('review_summaries')->insertGetId([
            'form_submission_id' => $seat['submission'], 'reviewer_id' => $seat['reviewer'], 'author_reviewer_id' => $seat['reviewer'],
            'status' => $open ? 'open' : 'resolved', 'summary_notes' => $text === '' ? self::EMPTY_NOTE : $text,
            'created_at' => $created, 'updated_at' => $row->utcDateTime('updated_at') ?? $created,
        ]);

        return [$summary, $created];
    }

    /**
     * @return array{FindingCode, string}|null
     */
    private static function unsentReason(LegacyRow $row): ?array
    {
        if (!$row->bool('is_submitted')) {
            return [FindingCode::UnsentDraft, 'catatan revisi belum dikirim reviewer'];
        }
        $blank = trim($row->nullableString('keterangan') ?? '') === '' && ($row->nullableString('file_path') ?? '') === '';

        return $blank && $row->nullableInt('submission_revision_status_id') === null ? [FindingCode::EmptyRow, 'catatan tanpa status, teks, dan file'] : null;
    }

    /**
     * @return array{submission: int, reviewer: int}|null
     */
    private function seatOf(MigrationContext $context, LegacyRow $row): ?array
    {
        $seatId = $context->ids->find('reviewer_submission_revisions', $row->int('reviewer_submission_revision_id'), 'submission_reviewers');

        return $seatId === null ? null : ($this->seats[$seatId] ?? null);
    }

    private function fix(MigrationContext $context, LegacyRow $row, FixTargets $targets): bool
    {
        if (!$row->bool('is_submitted')) {
            return self::skip($context, $row, FindingCode::UnsentDraft, 'perbaikan belum dikirim pengusul');
        }
        $target = self::fixTarget($context, $row, $targets);
        if ($target === null) {
            return self::skip($context, $row, FindingCode::OrphanReference, 'catatan atau pengusul tidak dimigrasikan, baris dilewati');
        }
        $at = $row->utcDateTime('created_at') ?? $row->utcDateTime('tanggal_perbaikan') ?? CarbonImmutable::now();
        $comment = DB::table('review_comments')->insertGetId([
            'review_summary_id' => $target['summary'], 'user_id' => $target['user'], 'reviewer_id' => null, 'parent_comment_id' => null,
            'comment_text' => self::FIX_TEXT, 'created_at' => $at, 'updated_at' => $row->utcDateTime('updated_at') ?? $at,
        ]);
        self::attach($context, $row, 'file_path_after', ['review_comment_attachments', 'review_comment_id', $comment, $at]);
        DB::table('activity_log')->insert(ResubmitAudit::row($target['submission'], $target['user'], $row->id(), $at));
        $context->ids->record('revision_fixes', $row->id(), 'review_comments', $comment);

        return true;
    }

    /**
     * @return array{summary: int, submission: int, user: int}|null
     */
    private static function fixTarget(MigrationContext $context, LegacyRow $row, FixTargets $targets): ?array
    {
        $summary = $targets->summaryFor($row);
        $profile = $context->ids->find('user_profiles', $row->int('user_profile_id'), 'user_profiles');
        $user = $profile === null ? null : DB::table('user_profiles')->where('id', $profile)->value('user_id');
        $submission = $summary === null ? null : DB::table('review_summaries')->where('id', $summary)->value('form_submission_id');
        if ($summary === null || !is_int($user) || !is_int($submission)) {
            return null;
        }

        return ['summary' => $summary, 'submission' => $submission, 'user' => $user];
    }

    /**
     * File hilang atau ditolak dilaporkan LegacyFiles; catatannya tetap masuk tanpa lampiran.
     *
     * @param  array{string, string, int, CarbonImmutable}  $target  tabel lampiran, kolom induk, id induk, waktu
     */
    private static function attach(MigrationContext $context, LegacyRow $row, string $column, array $target): void
    {
        $path = $context->files->import(self::NAME, $row, $column, new DocumentRule);
        if ($path !== null) {
            DB::table($target[0])->insert([$target[1] => $target[2], 'file_path' => $path, 'created_at' => $target[3], 'updated_at' => $target[3]]);
        }
    }

    private static function skip(MigrationContext $context, LegacyRow $row, FindingCode $code, string $detail): false
    {
        $context->report->add(new Finding(self::NAME, $code, $row->table(), $row->id(), $detail));

        return false;
    }

    /**
     * @return list<LegacyRow>
     */
    private static function rows(MigrationContext $context, string $table): array
    {
        $out = [];
        foreach (ArchivedRows::read($context, $table) as $original) {
            if (!RuleSkip::applies($context, self::NAME, $original)) {
                $out[] = $context->rules->apply($original);
            }
        }

        return $out;
    }
}
