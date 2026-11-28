<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\FormsV1\FormV1Anchor;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Kamus untuk langkah pengajuan, dibaca sekali per jalan: nama status, fokus riset dan kategori TKT v1,
 * pengajuan yang sudah dievaluasi, pemilik akun profil v2, dan sumber waktu turunan.
 */
final class SubmissionLookups
{
    /**
     * @param  array<int, true>  $evaluated
     * @param  array<int, string>  $statuses
     * @param  array<int, string>  $focuses
     * @param  array<int, string>  $levels
     * @param  array<int, int>  $users  id profil v2 => id user
     * @param  array<int, CarbonImmutable|null>  $opens  id periode v1 => open_time
     */
    private function __construct(
        private readonly array $evaluated,
        private readonly array $statuses,
        private readonly array $focuses,
        private readonly array $levels,
        private readonly array $users,
        private readonly array $opens,
        private readonly CarbonImmutable $anchor,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $users = [];
        foreach (DB::table('user_profiles')->get(['id', 'user_id']) as $raw) {
            $profile = LegacyRow::of('user_profiles', $raw);
            $users[$profile->id()] = $profile->int('user_id');
        }
        $opens = [];
        // B31 a — berkas aturan seperti langkah periode; temuan lewatinya dicatat di sana.
        foreach ($context->source->table('submission_periods')->get() as $raw) {
            $period = LegacyRow::of('submission_periods', $raw);
            if ($context->rules->skipReason('submission_periods', $period->id()) === null) {
                $opens[$period->id()] = $context->rules->apply($period)->localDateTime('open_time');
            }
        }
        $levels = [];
        foreach ($context->source->table('level_of_technology_readinesses')->get(['id', 'nama', 'tingkat']) as $raw) {
            $row = LegacyRow::of('level_of_technology_readinesses', $raw);
            $levels[$row->id()] = SubmissionAnswers::category($row->string('nama'), $row->nullableString('tingkat'));
        }

        return new self(
            EvaluatedSubmissions::ids($context),
            self::names($context, 'submission_statuses'),
            self::names($context, 'research_focuses'),
            $levels,
            $users,
            $opens,
            FormV1Anchor::read($context),
        );
    }

    /**
     * @return array{status: string, is_submitted: bool, derived: bool}|null
     */
    public function status(LegacyRow $submission): ?array
    {
        $id = $submission->nullableInt('submission_status_id');

        return V1Status::of($id === null ? null : ($this->statuses[$id] ?? null), $submission->bool('is_submitted'), isset($this->evaluated[$submission->id()]));
    }

    public function focus(LegacyRow $submission): ?string
    {
        $id = $submission->nullableInt('research_focus_id');

        return $id === null ? null : ($this->focuses[$id] ?? null);
    }

    public function level(LegacyRow $submission): ?string
    {
        $id = $submission->nullableInt('level_of_technology_readiness_id');

        return $id === null ? null : ($this->levels[$id] ?? null);
    }

    public function times(LegacyRow $submission): SubmissionTimes
    {
        $period = $submission->nullableInt('submission_period_id');

        return SubmissionTimes::of($submission, $period === null ? null : ($this->opens[$period] ?? null), $this->anchor);
    }

    public function user(int $v2ProfileId): ?int
    {
        return $this->users[$v2ProfileId] ?? null;
    }

    /**
     * Tabel acuan diarsipkan di sini karena dibaca sekali di sini (level TKT sudah diarsip MIG-2).
     *
     * @return array<int, string>
     */
    private static function names(MigrationContext $context, string $table): array
    {
        $names = [];
        foreach (ArchivedRows::read($context, $table) as $row) {
            $names[$row->id()] = $row->string('nama');
        }

        return $names;
    }
}
