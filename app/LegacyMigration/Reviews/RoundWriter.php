<?php

namespace App\LegacyMigration\Reviews;

use App\Enums\ReviewRoundKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menulis putaran RoundPlan untuk satu pengajuan lewat query builder (ADR 0020 butir 2). Putaran 1 selesai pada waktu
 * terakhir lembar atau catatan, putaran 2 pada balasan perbaikan terakhir atau perubahan terakhir pengajuan; peserta
 * yang lembarnya terkirim Selesai pada waktu kirimnya, yang lain pada akhir putarannya.
 */
final class RoundWriter
{
    public function __construct(private readonly RoundFacts $facts) {}

    /**
     * @param  list<array{kind: ReviewRoundKind, outcome: ?string, participants: 'all'|'note_holders', finished: bool}>  $plan
     * @return int jumlah putaran yang ditulis
     */
    public function write(int $submissionId, array $plan, CarbonImmutable $updated): int
    {
        [$starts, $ends] = $this->timeline($submissionId, $updated);
        foreach ($plan as $index => $round) {
            $this->writeRound($submissionId, $index + 1, $round, [$starts[$index + 1], $ends[$index + 1]]);
        }

        return count($plan);
    }

    /**
     * @return array{array<int, CarbonImmutable>, array<int, CarbonImmutable>} awal dan akhir putaran 1 dan 2
     */
    private function timeline(int $submissionId, CarbonImmutable $updated): array
    {
        $seats = $this->facts->seats($submissionId);
        $sheets = array_map(fn (array $seat): ?CarbonImmutable => $this->facts->sheetAt($seat['id']), $seats);
        $firstEnd = self::latest([...$sheets, ...array_column($this->facts->notes($submissionId), 'created')]) ?? $updated;
        $secondEnd = self::latest([$this->facts->replyAt($submissionId), $updated]) ?? $updated;

        return [[1 => self::earliest(array_column($seats, 'created')) ?? $firstEnd, 2 => $firstEnd], [1 => $firstEnd, 2 => $secondEnd]];
    }

    /**
     * @param  array{kind: ReviewRoundKind, outcome: ?string, participants: 'all'|'note_holders', finished: bool}  $round
     * @param  array{CarbonImmutable, CarbonImmutable}  $span  awal dan akhir putaran
     */
    private function writeRound(int $submissionId, int $number, array $round, array $span): void
    {
        $participants = $this->participants($round, $this->facts->seats($submissionId), $this->facts->notes($submissionId));
        [$start, $end] = $span;
        $roundId = DB::table('review_rounds')->insertGetId([
            'form_submission_id' => $submissionId, 'number' => $number, 'kind' => $round['kind']->value, 'outcome' => $round['outcome'],
            'completed_at' => $round['finished'] ? $end : null, 'created_at' => $start, 'updated_at' => $end,
        ]);
        $rows = [];
        foreach ($participants as $seat) {
            $rows[] = [
                'review_round_id' => $roundId, 'submission_reviewer_id' => $seat['id'], 'kind' => $round['kind']->value,
                'finished_at' => $this->finishedAt($round, $number, $seat['id'], $end), 'created_at' => $start, 'updated_at' => $start,
            ];
        }
        $rows === [] || DB::table('review_round_participants')->insert($rows);
    }

    /**
     * Pemegang catatan: putaran pemeriksaan berjalan hanya untuk pemegang catatan terbuka (BR-REV-16).
     *
     * @param  array{kind: ReviewRoundKind, outcome: ?string, participants: 'all'|'note_holders', finished: bool}  $round
     * @param  list<array{id: int, reviewer: int, created: CarbonImmutable}>  $seats
     * @param  list<array{reviewer: int, open: bool, created: CarbonImmutable}>  $notes
     * @return list<array{id: int, reviewer: int, created: CarbonImmutable}>
     */
    private function participants(array $round, array $seats, array $notes): array
    {
        if ($round['participants'] === 'all') {
            return $seats;
        }
        $holders = array_column(array_filter($notes, static fn (array $note): bool => $note['open'] || $round['finished']), 'reviewer');

        return array_values(array_filter($seats, static fn (array $seat): bool => in_array($seat['reviewer'], $holders, true)));
    }

    /**
     * @param  array{kind: ReviewRoundKind, outcome: ?string, participants: 'all'|'note_holders', finished: bool}  $round
     */
    private function finishedAt(array $round, int $number, int $seatId, CarbonImmutable $end): ?CarbonImmutable
    {
        $sheet = $number === 1 ? $this->facts->sheetAt($seatId) : null;
        if ($round['finished']) {
            return $sheet ?? $end;
        }

        return $round['kind'] === ReviewRoundKind::Assessment ? $sheet : null;
    }

    /**
     * @param  list<?CarbonImmutable>  $times
     */
    private static function latest(array $times): ?CarbonImmutable
    {
        $times = array_filter($times);

        return $times === [] ? null : max($times);
    }

    /**
     * @param  list<CarbonImmutable>  $times
     */
    private static function earliest(array $times): ?CarbonImmutable
    {
        return $times === [] ? null : min($times);
    }
}
