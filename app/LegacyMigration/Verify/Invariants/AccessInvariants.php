<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * BR-SM-07 — akses ber-scope atas pengajuan induk hasil migrasi. Laporan anak memakai tim induknya (W123), jadi
 * cukup induk yang diperiksa. Relasi yang dibaca isAccessibleBy dimuat per potongan supaya izin tidak dikueri per orang.
 */
final class AccessInvariants implements VerifyCheck
{
    public const NAME = 'invarian-akses';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $findings = new InvariantFindings($c, self::NAME);
        // Pengusul terhapus tidak bisa login sama sekali; ia dilaporkan invarian-akun (BR-IAM-10).
        $submissions = MigratedScope::parents()->whereHas('submittedBy')->with([
            'submittedBy' => static fn (Relation $user) => $user->with(['roles', 'permissions']),
            'researchMembers.userProfile.user' => static fn (Relation $user) => $user->with(['roles', 'permissions']),
            'submissionReviewers.reviewer:id,user_id',
        ]);
        foreach ($submissions->lazyById(MigratedScope::CHUNK) as $submission) {
            $this->check($findings, $submission);
        }
    }

    private function check(InvariantFindings $findings, FormSubmission $submission): void
    {
        if (!$submission->isAccessibleBy($submission->submittedBy)) {
            $findings->violation('form_submissions', $submission->id, "BR-SM-07: pengusul users#{$submission->submitted_by} tidak bisa membuka pengajuannya");
        }
        $exempt = self::activeReviewerUsers($submission) + [$submission->submitted_by => true];
        foreach (self::members($submission) as $userId => [$user, $active]) {
            $problem = self::memberProblem($submission, $user, $active, isset($exempt[$userId]));
            if ($problem !== null) {
                $findings->violation('form_submissions', $submission->id, $problem);
            }
        }
    }

    /**
     * Anggota aktif harus bisa masuk. Yang hanya anggota nonaktif tidak boleh, kecuali ia pengusul, reviewer aktif,
     * atau pemegang izin lihat semua ($exempt atau izin itu).
     */
    private static function memberProblem(FormSubmission $submission, User $user, bool $active, bool $exempt): ?string
    {
        if ($active) {
            return $submission->isAccessibleBy($user) ? null : "BR-SM-07: anggota aktif users#{$user->id} tidak bisa membuka pengajuan";
        }
        if ($exempt || $user->can('submissions.view-all') || !$submission->isAccessibleBy($user)) {
            return null;
        }

        return "BR-SM-07: anggota nonaktif users#{$user->id} masih bisa membuka pengajuan";
    }

    /**
     * Satu entri per pengguna: aktif bila salah satu baris anggotanya aktif.
     *
     * @return array<int, array{User, bool}>
     */
    private static function members(FormSubmission $submission): array
    {
        $members = [];
        foreach ($submission->researchMembers as $member) {
            $user = $member->userProfile->user;
            if ($user === null) {
                continue;
            }
            $members[$user->id] = [$user, ($members[$user->id][1] ?? false) || $member->status === 'active'];
        }

        return $members;
    }

    /**
     * @return array<int, true> id pengguna pemegang kursi reviewer aktif
     */
    private static function activeReviewerUsers(FormSubmission $submission): array
    {
        $users = [];
        foreach ($submission->submissionReviewers as $seat) {
            if ($seat->status === 'active') {
                $users[$seat->reviewer->user_id] = true;
            }
        }

        return $users;
    }
}
