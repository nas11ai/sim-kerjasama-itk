<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use Illuminate\Support\Facades\DB;

/**
 * Kamus untuk langkah pengajuan, dibaca sekali per jalan: nama status, fokus riset dan kategori TKT v1,
 * pengajuan yang sudah dievaluasi, dan pemilik akun profil v2.
 */
final class SubmissionLookups
{
    /**
     * @param  array<int, true>  $evaluated
     * @param  array<int, string>  $statuses
     * @param  array<int, string>  $focuses
     * @param  array<int, string>  $levels
     * @param  array<int, int>  $users  id profil v2 => id user
     */
    private function __construct(
        private readonly array $evaluated,
        private readonly array $statuses,
        private readonly array $focuses,
        private readonly array $levels,
        private readonly array $users,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $users = [];
        foreach (DB::table('user_profiles')->get(['id', 'user_id']) as $raw) {
            $profile = LegacyRow::of('user_profiles', $raw);
            $users[$profile->id()] = $profile->int('user_id');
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
        $rows = array_map(static fn (object $raw): LegacyRow => LegacyRow::of($table, $raw), $context->source->table($table)->orderBy('id')->get()->all());
        $context->archive->archive($table, $rows);
        $names = [];
        foreach ($rows as $row) {
            $names[$row->id()] = $row->string('nama');
        }

        return $names;
    }
}
