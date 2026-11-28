<?php

namespace App\LegacyMigration\Reviews;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use Illuminate\Support\Facades\DB;

/**
 * Catatan tempat perbaikan proposal v1 dipasang. v1 menautkan perbaikan ke catatan terbaru pengajuan saat itu, yang bisa
 * berupa baris kosong yang tidak dipindah; perbaikan itu dipasang ke catatan dipindah terbaru pengajuan yang sama.
 */
final class FixTargets
{
    /**
     * @param  array<int, int>  $submissionOf  id catatan v1 => id pengajuan v2
     * @param  array<int, int>  $latest  id pengajuan v2 => id catatan v2 terbaru
     */
    private function __construct(
        private readonly MigrationContext $context,
        private readonly array $submissionOf,
        private readonly array $latest,
    ) {}

    /**
     * @param  list<LegacyRow>  $revisions  semua baris submission_revisions sesudah berkas aturan
     */
    public static function of(MigrationContext $context, array $revisions): self
    {
        $seats = [];
        foreach (DB::table('submission_reviewers')->get(['id', 'form_submission_id']) as $raw) {
            $seat = LegacyRow::of('submission_reviewers', $raw);
            $seats[$seat->id()] = $seat->int('form_submission_id');
        }
        $submissionOf = [];
        foreach ($revisions as $revision) {
            $seat = $context->ids->find('reviewer_submission_revisions', $revision->int('reviewer_submission_revision_id'), 'submission_reviewers');
            if ($seat !== null && isset($seats[$seat])) {
                $submissionOf[$revision->id()] = $seats[$seat];
            }
        }
        $latest = [];
        foreach (DB::table('review_summaries')->orderBy('created_at')->orderBy('id')->get(['id', 'form_submission_id']) as $raw) {
            $summary = LegacyRow::of('review_summaries', $raw);
            $latest[$summary->int('form_submission_id')] = $summary->id();
        }

        return new self($context, $submissionOf, $latest);
    }

    public function summaryFor(LegacyRow $fix): ?int
    {
        $revision = $fix->int('submission_revision_id');
        $mapped = $this->context->ids->find('submission_revisions', $revision, 'review_summaries');
        if ($mapped !== null) {
            return $mapped;
        }
        $submission = $this->submissionOf[$revision] ?? null;

        return $submission === null ? null : ($this->latest[$submission] ?? null);
    }
}
