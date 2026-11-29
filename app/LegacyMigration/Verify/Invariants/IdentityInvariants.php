<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\Enums\VerificationStatus;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateUsers;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Akun hasil migrasi (desain §5 butir 4) dan pengusul pengajuan hasil migrasi.
 */
final class IdentityInvariants implements VerifyCheck
{
    public const NAME = 'invarian-akun';

    private const RULE = 'pada akun aktif (desain §5 butir 4)';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $findings = new InvariantFindings($c, self::NAME);
        $this->accounts($c, $findings);
        $this->proposers($findings);
    }

    /**
     * BR-IAM-04 — akun aktif v1 dianggap terverifikasi. Pendaftar v1 tanpa status (keputusan builder MIG-2 butir 2)
     * bukan akun aktif v1, jadi tidak ikut.
     */
    private function accounts(VerifyContext $c, InvariantFindings $findings): void
    {
        $registrants = $c->migrate->findingIds(MigrateUsers::NAME, 'users', [FindingCode::UnverifiedRegistration]);
        $rows = DB::table('legacy_id_maps as m')->join('users as u', 'u.id', '=', 'm.target_id')->leftJoin('user_profiles as p', 'p.user_id', '=', 'u.id')
            ->where('m.source_table', 'users')->where('m.target_table', 'users')->where('u.is_active', true)->whereNull('u.deleted_at')
            ->select(['m.source_id', 'u.id', 'u.email_verified_at', 'p.verification_status']);
        foreach ($rows->lazyById(MigratedScope::CHUNK, 'u.id', 'id') as $raw) {
            $row = LegacyRow::of('users', $raw);
            if (isset($registrants[$row->int('source_id')])) {
                continue;
            }
            if ($row->nullableString('email_verified_at') === null) {
                $findings->violation('users', $row->id(), 'BR-IAM-04: email_verified_at kosong '.self::RULE);
            }
            $profile = $row->nullableString('verification_status');
            if ($profile !== null && $profile !== VerificationStatus::Active->value) {
                $findings->violation('users', $row->id(), "BR-IAM-04: profil {$profile} ".self::RULE);
            }
        }
    }

    /**
     * BR-IAM-10 — pengajuan berjalan butuh pengusul aktif; keputusan v1 dengan pengusul nonaktif diterima (keputusan builder 9).
     */
    private function proposers(InvariantFindings $findings): void
    {
        $rows = DB::table('form_submissions as s')->join('users as u', 'u.id', '=', 's.submitted_by')
            ->leftJoin('form_submissions as parent', 'parent.id', '=', 's.parent_submission_id')
            ->where(static fn (Builder $q) => $q->whereNotNull('s.legacy_id')->orWhereNotNull('parent.legacy_id'))
            ->where(static fn (Builder $q) => $q->where('u.is_active', false)->orWhereNotNull('u.deleted_at'))
            ->select(['s.id', 's.status', 's.submitted_by', 'u.deleted_at']);
        foreach ($rows->lazyById(MigratedScope::CHUNK, 's.id', 'id') as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $status = $row->string('status');
            $state = $row->nullableString('deleted_at') === null ? 'nonaktif' : 'terhapus';
            $detail = "BR-IAM-10: pengusul users#{$row->int('submitted_by')} {$state} pada pengajuan {$status}";
            if (in_array($status, MigratedScope::RUNNING, true)) {
                $findings->violation('form_submissions', $row->id(), $detail);

                continue;
            }
            $findings->accepted('form_submissions', $row->id(), "{$detail} yang sudah diputus");
        }
    }
}
