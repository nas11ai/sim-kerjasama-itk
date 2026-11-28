<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Reviews\ParentSubmissions;
use App\LegacyMigration\Reviews\ProposalScores;
use App\LegacyMigration\Reviews\ReviewSeats;
use App\LegacyMigration\Reviews\Seat;
use App\LegacyMigration\Reviews\SheetWriter;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\States\Submission\Approved;
use App\States\Submission\Rejected;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Kursi reviewer v1 dan skornya dalam keadaan akhir (ADR 0020): satu kursi aktif per (pengajuan, reviewer), satu lembar
 * terkirim per versi yang dinilai, dan pakuan versi per kohort (keputusan builder 6-7). Putaran ditulis langkah putaran.
 */
final class MigrateReviews implements Step
{
    public const NAME = 'review';

    private const DECIDED = [Approved::class, Rejected::class];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $seatRows = self::rows($context, 'reviewer_submission_revisions');
        $evaluations = [];
        foreach (self::rows($context, 'submission_evaluations') as $row) {
            $evaluations[$row->int('reviewer_submission_revision_id')][] = $row;
        }
        $byId = [];
        foreach ($seatRows as $row) {
            $byId[$row->id()] = $row;
        }

        $parents = ParentSubmissions::load();
        $scores = ProposalScores::load($context);
        $sheets = SheetWriter::load();
        $seats = 0;
        foreach (ReviewSeats::group($seatRows, self::lastEvaluations($evaluations), $context) as $seat) {
            $parent = $parents->find($seat->submissionId);
            if ($parent === null) {
                $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'reviewer_submission_revisions', $seat->winnerId, 'pengajuan induk tidak ada di v2, baris dilewati'));

                continue;
            }
            $created = $byId[$seat->winnerId]->utcDateTime('created_at') ?? $parent['created'];
            $byVersion = $scores->of($evaluations[$seat->winnerId] ?? [], $created);
            $seatId = self::seat($seat, $byId[$seat->winnerId], $created, self::evaluationStatus($byVersion !== [], $parent['status']));
            $context->ids->recordMany('reviewer_submission_revisions', 'submission_reviewers', array_fill_keys([$seat->winnerId, ...$seat->loserIds], $seatId));
            if ($byVersion !== []) {
                $sheets->write($seatId, $created, $byVersion, ['period' => $parent['period'], 'step' => $parent['step']]);
            }
            $seats++;
        }
        $answers = $sheets->flush();
        $sheets->pins->write();

        $context->report->count(new RowCount(self::NAME, 'reviewer_submission_revisions', count($seatRows), 'submission_reviewers', $seats));
        $context->report->count(new RowCount(self::NAME, 'submission_evaluations', array_sum(array_map('count', $evaluations)), 'review_form_field_responses', $answers));
    }

    /**
     * Keputusan builder 6 — kursi tanpa lembar di pengajuan yang sudah diputus tidak lagi ditunggu.
     */
    private static function evaluationStatus(bool $hasSheets, string $status): string
    {
        $decided = array_map(static fn (string $state): string => $state::$name, self::DECIDED);

        return match (true) {
            $hasSheets => 'completed',
            in_array($status, $decided, true) => 'not_required',
            default => 'pending',
        };
    }

    private static function seat(Seat $seat, LegacyRow $row, CarbonImmutable $created, string $evaluationStatus): int
    {
        return DB::table('submission_reviewers')->insertGetId([
            'form_submission_id' => $seat->submissionId, 'reviewer_id' => $seat->reviewerId, 'status' => 'active',
            'evaluation_status' => $evaluationStatus, 'created_at' => $created, 'updated_at' => $row->utcDateTime('updated_at') ?? $created,
        ]);
    }

    /**
     * @param  array<int, list<LegacyRow>>  $evaluations
     * @return array<int, CarbonImmutable> id kursi v1 => waktu skor terakhirnya
     */
    private static function lastEvaluations(array $evaluations): array
    {
        $last = [];
        foreach ($evaluations as $seat => $rows) {
            foreach ($rows as $row) {
                $at = $row->utcDateTime('created_at') ?? $row->utcDateTime('updated_at');
                if ($at !== null && (!isset($last[$seat]) || $at->gt($last[$seat]))) {
                    $last[$seat] = $at;
                }
            }
        }

        return $last;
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
