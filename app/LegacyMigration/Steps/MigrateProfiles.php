<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Files\AvatarRule;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use Illuminate\Support\Facades\DB;

/**
 * Profil v1 menjadi user_profiles v2. Kolom tanpa padanan v2 (SINTA, Scopus, NIP, jabatan, dan
 * sebagainya) hanya diarsip. Pengguna terpetakan tanpa profil v1 mendapat profil minimal.
 */
final class MigrateProfiles implements Step
{
    public const NAME = 'profil';

    private const SOURCE = 'user_profiles';

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * BR-IAM-02 — NIDN unik; '', '-' dan angka nol semua berarti belum diisi, bukan nilai yang bentrok.
     */
    public static function normalizeNidn(?string $nidn): ?string
    {
        $value = self::blankToNull($nidn);

        return $value === null || preg_match('/\A0+\z/', $value) === 1 ? null : $value;
    }

    public function run(MigrationContext $context): void
    {
        $scan = $this->scan($context);
        $scan->assertNoDuplicateNidn();

        $pending = $this->pendingUserIds();
        foreach ($scan->mapped as $profile) {
            $this->insert($context, $profile, $pending);
        }
        $this->createMinimalProfiles($context, $scan, $pending);

        $context->report->count(new RowCount(self::NAME, self::SOURCE, $scan->sourceRows, self::SOURCE, count($scan->mapped)));
    }

    private function scan(MigrationContext $context): ProfileScan
    {
        $scan = new ProfileScan;
        $rows = [];
        foreach ($context->source->table(self::SOURCE)->orderBy('id')->get() as $raw) {
            $rows[] = LegacyRow::of(self::SOURCE, $raw);
        }
        $context->archive->archive(self::SOURCE, $rows);
        $scan->sourceRows = count($rows);

        foreach ($rows as $original) {
            $legacyUserId = $original->nullableInt('user_id');
            if ($legacyUserId !== null) {
                $scan->profiledUsers[$legacyUserId] = true;
            }
            if (RuleSkip::applies($context, self::NAME, $original)) {
                continue;
            }
            $row = $context->rules->apply($original);
            $userId = $this->userIdOf($context, $row);
            if ($userId === null) {
                $this->reportUnmappedUser($context, $row);

                continue;
            }
            $scan->mapped[] = new MappedProfile($row, $userId, self::normalizeNidn($row->nullableString('nidn')));
        }

        return $scan;
    }

    private function reportUnmappedUser(MigrationContext $context, LegacyRow $profile): void
    {
        $legacyUserId = $profile->nullableInt('user_id');
        $skipped = $legacyUserId !== null && $context->rules->skipReason('users', $legacyUserId) !== null;
        $context->report->add($skipped
            ? new Finding(self::NAME, FindingCode::SkippedByRule, self::SOURCE, $profile->id(), 'pengguna dilewati')
            : new Finding(self::NAME, FindingCode::OrphanReference, self::SOURCE, $profile->id(), 'pengguna tidak terpetakan'));
    }

    private function userIdOf(MigrationContext $context, LegacyRow $row): ?int
    {
        $legacyUserId = $row->nullableInt('user_id');

        return $legacyUserId === null ? null : $context->ids->find('users', $legacyUserId, 'users');
    }

    /**
     * Id users v2 yang masih pendaftar baru: aktif tetapi belum verifikasi email (keputusan builder 2).
     *
     * @return array<int, true>
     */
    private function pendingUserIds(): array
    {
        $pending = [];
        foreach (DB::table('users')->whereNull('email_verified_at')->where('is_active', true)->get(['id']) as $raw) {
            $pending[LegacyRow::of('users', $raw)->id()] = true;
        }

        return $pending;
    }

    /**
     * @param  array<int, true>  $pending
     */
    private function insert(MigrationContext $context, MappedProfile $profile, array $pending): void
    {
        $row = $profile->row;
        $studyProgramId = $row->nullableInt('study_program_id');
        $id = DB::table(self::SOURCE)->insertGetId([
            'user_id' => $profile->userId,
            'organization_id' => $studyProgramId === null ? null : $context->ids->require('study_programs', $studyProgramId, 'organizations'),
            'nidn' => $profile->nidn,
            'verification_status' => $this->statusOf($profile->userId, $pending),
            'phone' => self::blankToNull($row->nullableString('nomor_telepon')),
            'photo_path' => $context->files->import(self::NAME, $row, 'avatar_file_path', new AvatarRule),
            'created_at' => $row->utcDateTime('created_at'),
            'updated_at' => $row->utcDateTime('updated_at'),
        ]);
        $context->ids->record(self::SOURCE, $row->id(), self::SOURCE, $id);
    }

    /**
     * @param  array<int, true>  $pending
     */
    private function createMinimalProfiles(MigrationContext $context, ProfileScan $scan, array $pending): void
    {
        foreach ($context->source->table('users')->orderBy('id')->get(['id', 'created_at', 'updated_at']) as $raw) {
            $legacyUser = LegacyRow::of('users', $raw);
            $legacyUserId = $legacyUser->id();
            $userId = $context->ids->find('users', $legacyUserId, 'users');
            if ($userId === null || isset($scan->profiledUsers[$legacyUserId])) {
                continue;
            }
            DB::table(self::SOURCE)->insert([
                'user_id' => $userId,
                'verification_status' => $this->statusOf($userId, $pending),
                'created_at' => $legacyUser->utcDateTime('created_at'),
                'updated_at' => $legacyUser->utcDateTime('updated_at'),
            ]);
            $context->report->add(new Finding(self::NAME, FindingCode::UserWithoutProfile, 'users', $legacyUserId, 'profil minimal dibuat'));
        }
    }

    /**
     * BR-IAM-04 — pendaftar belum verifikasi email berstatus pending, akun lama sudah active.
     *
     * @param  array<int, true>  $pending
     */
    private function statusOf(int $userId, array $pending): string
    {
        return isset($pending[$userId]) ? 'pending' : 'active';
    }

    private static function blankToNull(?string $value): ?string
    {
        $trimmed = $value === null ? '' : trim($value);

        return $trimmed === '' || $trimmed === '-' ? null : $trimmed;
    }
}
