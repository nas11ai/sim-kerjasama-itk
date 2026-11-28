<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MemberWinners;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use App\Models\ResearchMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Anggota pengajuan v1 menjadi research_members. Baris pengusul (profil = submitted_by) tidak ditulis. Disetujui dan
 * Anggota aktif; Menunggu Persetujuan dan Ditolak tidak aktif sehingga tidak lolos isAccessibleBy() (BR-SM-07).
 * Pasangan (pengajuan, profil) ganda digabung: aktif menang, lalu id terkecil.
 */
final class MigrateResearchMembers implements Step
{
    public const NAME = 'anggota';

    private const BATCH = 500;

    private const STATUSES = ['Disetujui' => 'active', 'Anggota' => 'active', 'Menunggu Persetujuan' => 'inactive', 'Ditolak' => 'inactive'];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        $names = $this->statusNames($context);
        $winners = new MemberWinners($context, self::NAME);
        [$total, $leaders] = [0, 0];
        foreach ($context->source->table('submission_members')->orderBy('id')->get()->chunk(self::BATCH) as $chunk) {
            $originals = array_map(static fn (object $raw): LegacyRow => LegacyRow::of('submission_members', $raw), $chunk->all());
            foreach ($originals as $original) {
                $candidate = $this->candidate($context, $submissions, $names, $original);
                $leaders += $candidate === true ? 1 : 0;
                if (is_array($candidate)) {
                    $winners->add($candidate);
                }
            }
            $context->archive->archive('submission_members', $originals);
            $total += count($originals);
        }
        $context->archive->archive('submission_member_statuses', array_map(static fn (object $raw): LegacyRow => LegacyRow::of('submission_member_statuses', $raw), $context->source->table('submission_member_statuses')->orderBy('id')->get()->all()));
        $rows = $winners->rows();
        foreach (array_chunk($rows, self::BATCH) as $batch) {
            DB::table('research_members')->insert($batch);
        }
        $context->report->count(new RowCount(self::NAME, 'submission_members', $total, 'research_members', count($rows)));
        $context->report->count(new RowCount(self::NAME, 'submission_members', $leaders, 'form_submissions.submitted_by', $leaders));
    }

    /**
     * @param  array<int, string>  $names
     * @return true|array{id: int, row: array<string, int|string|CarbonImmutable|null>}|null true = baris pengusul
     */
    private function candidate(MigrationContext $context, MigratedSubmissions $submissions, array $names, LegacyRow $original): array|true|null
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $row = $context->rules->apply($original);
        $submission = $submissions->find($row->int('submission_id'));
        $profile = $context->ids->find('user_profiles', $row->int('user_profile_id'), 'user_profiles');
        if ($submission === null || $profile === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submission_members', $row->id(), 'pengajuan atau profil anggota tidak dimigrasikan, baris dilewati'));

            return null;
        }
        if ($submissions->leaderProfile($row->int('submission_id')) === $row->int('user_profile_id')) {
            return true;
        }
        $status = $this->status($context, $names, $row);

        return $status === null ? null : ['id' => $row->id(), 'row' => [
            'form_submission_id' => $submission, 'user_profile_id' => $profile, 'role' => ResearchMember::ROLE_MEMBER, 'status' => $status,
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ]];
    }

    /**
     * @param  array<int, string>  $names
     */
    private function status(MigrationContext $context, array $names, LegacyRow $row): ?string
    {
        $status = self::STATUSES[$names[$row->int('submission_member_status_id')] ?? ''] ?? null;
        if ($status === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::UnknownStatus, 'submission_members', $row->id(), 'status anggota tidak dikenal, baris dilewati'));
        }

        return $status;
    }

    /**
     * @return array<int, string>
     */
    private function statusNames(MigrationContext $context): array
    {
        $names = [];
        foreach ($context->source->table('submission_member_statuses')->get(['id', 'nama']) as $raw) {
            $row = LegacyRow::of('submission_member_statuses', $raw);
            $names[$row->id()] = trim($row->string('nama'));
        }

        return $names;
    }
}
