<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Reviews\ParentSubmissions;
use App\LegacyMigration\Step;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Resubmitted;
use App\States\Submission\Submitted;
use App\States\Submission\UnderReview;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Daftar tindak lanjut operator di laporan, hanya dari data v2: pengajuan v1 yang masih menunggu keputusan beserta
 * keadaan putarannya, dan kursi reviewer yang orangnya pengusul atau anggota aktif pengajuan itu (BR-REV-02). Keputusan
 * v1 tidak dibuka ulang (keputusan builder 13).
 */
final class MigrateOperatorFollowUps implements Step
{
    public const NAME = 'tindak-lanjut';

    private const KINDS = ['assessment' => 'penilaian', 'recheck' => 'pemeriksaan'];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $waiting = array_map(static fn (string $state): string => $state::$name, [Submitted::class, UnderReview::class, NeedsRevision::class, Resubmitted::class]);
        $parents = ParentSubmissions::load()->all();
        uasort($parents, static fn (array $a, array $b): int => $a['legacy'] <=> $b['legacy']);
        $open = self::openPeriods();
        foreach ($parents as $id => $parent) {
            if (!in_array($parent['status'], $waiting, true)) {
                continue;
            }
            $period = isset($open[$parent['period'] ?? 0]) ? 'aktif' : 'tertutup';
            $detail = "{$parent['status']}, periode {$period}, ".self::roundState($id);
            $context->report->add(new Finding(self::NAME, FindingCode::OperatorFollowUp, 'submissions', $parent['legacy'], $detail));
        }
        self::conflicts($context);
    }

    /**
     * Periode aktif: tanggal terakhir kalendernya masih di depan.
     *
     * @return array<int, true>
     */
    private static function openPeriods(): array
    {
        $open = [];
        foreach (DB::table('submission_dates')->groupBy('submission_period_id')->havingRaw('max(datetime) >= ?', [now()])->pluck('submission_period_id') as $period) {
            $open[LegacyRow::of('submission_dates', (object) ['id' => $period])->id()] = true;
        }

        return $open;
    }

    private static function roundState(int $submissionId): string
    {
        $round = DB::table('review_rounds')->where('form_submission_id', $submissionId)->orderByDesc('number')->first(['id', 'number', 'kind', 'completed_at']);
        if ($round === null) {
            $seats = DB::table('submission_reviewers')->where('form_submission_id', $submissionId)->where('status', 'active')->count();

            return $seats === 0 ? 'belum ada penilai' : "{$seats} penilai tanpa putaran";
        }
        $row = LegacyRow::of('review_rounds', $round);
        $name = 'putaran '.$row->int('number').' '.(self::KINDS[$row->string('kind')] ?? $row->string('kind'));
        if ($row->nullableString('completed_at') !== null) {
            return "{$name} selesai";
        }
        $participants = DB::table('review_round_participants')->where('review_round_id', $row->id());
        $finished = (clone $participants)->whereNotNull('finished_at')->count();

        return "{$name} berjalan ({$finished} dari {$participants->count()} selesai)";
    }

    /**
     * BR-REV-02 — kursi migrasi (proposal dan monev) yang reviewernya pengusul atau anggota aktif pengajuan induknya.
     */
    private static function conflicts(MigrationContext $context): void
    {
        $seats = DB::table('submission_reviewers as seat')
            ->join('reviewers', 'reviewers.id', '=', 'seat.reviewer_id')
            ->join('form_submissions as report', 'report.id', '=', 'seat.form_submission_id')
            ->join('form_submissions as owner', 'owner.id', '=', DB::raw('coalesce(report.parent_submission_id, report.id)'))
            ->joinSub(self::sources(), 'source', 'source.target_id', '=', 'seat.id')
            ->where(fn (Builder $conflict) => $conflict->whereColumn('owner.submitted_by', 'reviewers.user_id')
                ->orWhereExists(fn (Builder $member) => $member->from('research_members')
                    ->join('user_profiles', 'user_profiles.id', '=', 'research_members.user_profile_id')
                    ->whereColumn('research_members.form_submission_id', 'owner.id')
                    ->whereColumn('user_profiles.user_id', 'reviewers.user_id')
                    ->where('research_members.status', 'active')))
            ->orderBy('seat.id')
            ->get(['source.source_table as source_table', 'source.source_id as source_id']);
        foreach ($seats as $raw) {
            $seat = LegacyRow::of('submission_reviewers', $raw);
            $context->report->add(new Finding(self::NAME, FindingCode::OperatorFollowUp, $seat->string('source_table'), $seat->int('source_id'), 'reviewer juga anggota pengajuan (BR-REV-02)'));
        }
    }

    /**
     * Baris v1 asal tiap kursi: kursi pemenang id terkecil di antara baris yang digabung.
     */
    private static function sources(): Builder
    {
        return DB::table('legacy_id_maps')->where('target_table', 'submission_reviewers')
            ->groupBy('target_id', 'source_table')
            ->select(['target_id', 'source_table', DB::raw('min(source_id) as source_id')]);
    }
}
