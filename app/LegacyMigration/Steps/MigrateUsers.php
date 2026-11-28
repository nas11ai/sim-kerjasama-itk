<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Exceptions\DuplicateEmail;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pengguna v1 menjadi users v2 dengan hash bcrypt apa adanya (kata sandi lama tetap berlaku)
 * dan peran Spatie ditulis langsung ke model_has_roles. Rahasia (hash, token, sesi) tidak
 * pernah masuk arsip atau laporan.
 */
final class MigrateUsers implements Step
{
    public const NAME = 'pengguna';

    public const ROLE_MAP = [
        'Super Admin' => ['admin'],
        'Admin' => ['operator'],
        'Ketua Jurusan' => ['researcher'],
        'Kepala Program Studi' => ['researcher'],
        'Penjamin Mutu' => ['researcher'],
        'Dosen' => ['researcher'],
        'Tenaga Kependidikan' => ['researcher'],
        'Dekan' => ['researcher'],
    ];

    public const ARCHIVE_DROP = ['password', 'remember_token', 'last_session_id', 'session_expires_at'];

    private const SOURCE = 'users';

    private const CHUNK = 500;

    public function __construct(private readonly RoleWriter $roleWriter) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $verifiedAt = CarbonImmutable::now();
        $directory = new UserDirectory($context);
        $roles = new UserRoles($context, $directory);
        $emails = new UserEmails;
        $sourceRows = 0;
        $migrated = 0;

        $context->source->table(self::SOURCE)->orderBy('id')->chunkById(self::CHUNK, function (Collection $chunk) use ($context, $verifiedAt, $directory, $roles, $emails, &$sourceRows, &$migrated): void {
            $originals = $chunk->map(static fn (object $raw): LegacyRow => LegacyRow::of(self::SOURCE, $raw))->all();
            $sourceRows += count($originals);
            $context->archive->archive(self::SOURCE, $originals, self::ARCHIVE_DROP);

            foreach ($originals as $original) {
                if (RuleSkip::applies($context, self::NAME, $original)) {
                    continue;
                }
                $account = $directory->account($context->rules->apply($original));
                if (!$emails->claim(UserEmails::normalize($account->row->string('email')), $account->row->id())) {
                    continue;
                }
                $this->migrate($context, $account, $roles, $verifiedAt);
                $migrated++;
            }
        });

        $collisions = $emails->collidingIds();
        if ($collisions !== []) {
            throw DuplicateEmail::for($collisions);
        }

        $this->roleWriter->flush();
        $context->report->count(new RowCount(self::NAME, self::SOURCE, $sourceRows, 'users', $migrated));
    }

    private function migrate(MigrationContext $context, UserAccount $account, UserRoles $roles, CarbonImmutable $verifiedAt): void
    {
        $this->reportStatus($context, $account);
        $userId = DB::table('users')->insertGetId($this->attributes($context, $account, $verifiedAt));
        $context->ids->record(self::SOURCE, $account->row->id(), 'users', $userId);

        foreach ($roles->of($account) as $role) {
            $this->roleWriter->assign($userId, $role);
        }
    }

    private function reportStatus(MigrationContext $context, UserAccount $account): void
    {
        $detail = match (true) {
            $account->isRegistrant() => [FindingCode::UnverifiedRegistration, 'status v1 kosong, dimigrasi sebagai pendaftar belum verifikasi'],
            in_array($account->status, ['Aktif', 'Diblokir'], true) => null,
            default => [FindingCode::InvalidValue, 'status v1 tidak dikenal'],
        };
        if ($detail === null) {
            return;
        }
        $context->report->add(new Finding(self::NAME, $detail[0], self::SOURCE, $account->row->id(), $detail[1]));
    }

    /**
     * @return array<string, scalar|CarbonImmutable|null>
     */
    private function attributes(MigrationContext $context, UserAccount $account, CarbonImmutable $verifiedAt): array
    {
        $row = $account->row;
        $email = UserEmails::normalize($row->string('email'));
        if ($email !== trim($row->string('email'))) {
            $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, self::SOURCE, $row->id(), 'email dikecilkan'));
        }

        return [
            'name' => $this->nameOf($context, $account, $email),
            'email' => $email,
            'password' => $row->string('password'),
            'remember_token' => null,
            // BR-IAM-05 — hanya Diblokir dan status asing nonaktif; pendaftar tetap aktif tapi belum terverifikasi (keputusan builder 2 dan 3).
            'is_active' => $account->isRegistrant() || $account->status === 'Aktif',
            // Desain §5.4 — akun lama yang sudah aktif dianggap terverifikasi; pendaftar tidak.
            'email_verified_at' => $row->utcDateTime('email_verified_at') ?? ($account->isRegistrant() ? null : $verifiedAt),
            'created_at' => $row->utcDateTime('created_at'),
            'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    private function nameOf(MigrationContext $context, UserAccount $account, string $email): string
    {
        $name = trim($account->profile['nama'] ?? '');
        if ($name !== '') {
            return $name;
        }
        $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, self::SOURCE, $account->row->id(), 'nama dari email'));

        return explode('@', $email)[0];
    }
}
