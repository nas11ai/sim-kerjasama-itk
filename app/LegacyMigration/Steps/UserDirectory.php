<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Tabel pendukung users v1 (status, peran, profil) dibaca sekali per jalan.
 */
final class UserDirectory
{
    /** @var array<int, string> */
    private readonly array $statuses;

    /** @var array<int, string> */
    private readonly array $roles;

    /** @var array<int, array{id: int, nama: string}> profil per id user v1 */
    private readonly array $profiles;

    public function __construct(private readonly MigrationContext $context)
    {
        $this->statuses = $this->namesOf('user_statuses');
        $this->roles = $this->namesOf('roles');
        $this->profiles = $this->profilesByUser();
    }

    public function account(LegacyRow $row): UserAccount
    {
        $statusId = $row->nullableInt('user_status_id');

        return new UserAccount($row, $statusId === null ? null : ($this->statuses[$statusId] ?? ''), $this->profiles[$row->id()] ?? null);
    }

    /**
     * Nama peran v1, '' bila id-nya tidak ada di tabel roles, null bila akun tanpa peran.
     */
    public function roleName(LegacyRow $row): ?string
    {
        $roleId = $row->nullableInt('role_id');

        return $roleId === null ? null : ($this->roles[$roleId] ?? '');
    }

    public function hasSubmitted(int $profileId): bool
    {
        return $this->context->source->table('submissions')->where('user_profile_id', $profileId)->exists()
            || $this->context->source->table('submission_members')->where('user_profile_id', $profileId)->exists();
    }

    /**
     * @return array<int, string>
     */
    private function namesOf(string $table): array
    {
        $names = [];
        foreach ($this->context->source->table($table)->get() as $raw) {
            $row = LegacyRow::of($table, $raw);
            $names[$row->id()] = trim($row->string('nama'));
        }

        return $names;
    }

    /**
     * @return array<int, array{id: int, nama: string}>
     */
    private function profilesByUser(): array
    {
        $profiles = [];
        foreach ($this->context->source->table('user_profiles')->orderBy('id')->get() as $raw) {
            $row = LegacyRow::of('user_profiles', $raw);
            $userId = $row->nullableInt('user_id');
            if ($userId === null) {
                continue;
            }
            $profiles[$userId] ??= ['id' => $row->id(), 'nama' => $row->nullableString('nama') ?? ''];
        }

        return $profiles;
    }
}
