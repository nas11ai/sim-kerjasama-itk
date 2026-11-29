<?php

namespace App\LegacyMigration\Reviews;

use App\LegacyMigration\LegacyRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bahan putaran yang sudah tertulis di v2 oleh langkah review dan revisi: kursi aktif, waktu lembar terakhir per kursi,
 * catatan, dan balasan perbaikan terakhir per pengajuan. Langkah putaran tidak membaca sumber v1.
 */
final class RoundFacts
{
    /**
     * @param  array<int, list<array{id: int, reviewer: int, created: CarbonImmutable}>>  $seats  id pengajuan =>
     * @param  array<int, CarbonImmutable>  $sheets  id kursi => lembar terkirim terakhir
     * @param  array<int, list<array{reviewer: int, open: bool, created: CarbonImmutable}>>  $notes  id pengajuan =>
     * @param  array<int, CarbonImmutable>  $replies  id pengajuan => balasan terakhir
     */
    private function __construct(
        private readonly array $seats,
        private readonly array $sheets,
        private readonly array $notes,
        private readonly array $replies,
    ) {}

    public static function load(): self
    {
        $seats = [];
        foreach (DB::table('submission_reviewers')->where('status', 'active')->orderBy('id')->get(['id', 'form_submission_id', 'reviewer_id', 'created_at']) as $raw) {
            $row = LegacyRow::of('submission_reviewers', $raw);
            $seats[$row->int('form_submission_id')][] = ['id' => $row->id(), 'reviewer' => $row->int('reviewer_id'), 'created' => self::time($row, 'created_at')];
        }
        $notes = [];
        foreach (DB::table('review_summaries')->orderBy('id')->get(['id', 'form_submission_id', 'reviewer_id', 'status', 'created_at']) as $raw) {
            $row = LegacyRow::of('review_summaries', $raw);
            $notes[$row->int('form_submission_id')][] = ['reviewer' => $row->int('reviewer_id'), 'open' => $row->string('status') === 'open', 'created' => self::time($row, 'created_at')];
        }
        $sheets = self::latest(DB::table('review_form_responses')
            ->join('reviewer_form_assignments', 'reviewer_form_assignments.id', '=', 'review_form_responses.reviewer_form_assignment_id')
            ->where('review_form_responses.status', SheetWriter::SUBMITTED)
            ->groupBy('reviewer_form_assignments.submission_reviewer_id')
            ->get(['reviewer_form_assignments.submission_reviewer_id as id', DB::raw('max(review_form_responses.submitted_at) as at')])->all());
        $replies = self::latest(DB::table('review_comments')
            ->join('review_summaries', 'review_summaries.id', '=', 'review_comments.review_summary_id')
            ->groupBy('review_summaries.form_submission_id')
            ->get(['review_summaries.form_submission_id as id', DB::raw('max(review_comments.created_at) as at')])->all());

        return new self($seats, $sheets, $notes, $replies);
    }

    /**
     * @return list<array{id: int, reviewer: int, created: CarbonImmutable}>
     */
    public function seats(int $submissionId): array
    {
        return $this->seats[$submissionId] ?? [];
    }

    /**
     * @return list<array{reviewer: int, open: bool, created: CarbonImmutable}>
     */
    public function notes(int $submissionId): array
    {
        return $this->notes[$submissionId] ?? [];
    }

    public function sheetAt(int $seatId): ?CarbonImmutable
    {
        return $this->sheets[$seatId] ?? null;
    }

    public function replyAt(int $submissionId): ?CarbonImmutable
    {
        return $this->replies[$submissionId] ?? null;
    }

    /**
     * @param  array<int, object>  $rows  baris {id, at}
     * @return array<int, CarbonImmutable>
     */
    private static function latest(array $rows): array
    {
        $out = [];
        foreach ($rows as $raw) {
            $row = LegacyRow::of('review_rounds', $raw);
            $at = $row->nullableString('at');
            if ($at !== null) {
                $out[$row->id()] = CarbonImmutable::parse($at);
            }
        }

        return $out;
    }

    private static function time(LegacyRow $row, string $column): CarbonImmutable
    {
        return CarbonImmutable::parse($row->nullableString($column) ?? 'now');
    }
}
