<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;

/**
 * Peran v2 untuk satu akun v1 (Keputusan builder 1 dan 2); akun yang perannya tidak
 * bisa dipetakan tidak mendapat peran dan dilaporkan.
 */
final readonly class UserRoles
{
    private const OPERATOR = 'Admin';

    public function __construct(
        private MigrationContext $context,
        private UserDirectory $directory,
    ) {}

    /**
     * @return list<string>
     */
    public function of(UserAccount $account): array
    {
        if ($account->isRegistrant()) {
            return ['researcher'];
        }

        $name = $this->directory->roleName($account->row);
        if ($name === null) {
            return $this->unmapped($account, FindingCode::UserWithoutRole, 'akun tanpa peran v1');
        }

        $roles = MigrateUsers::ROLE_MAP[$name] ?? null;
        if ($roles === null) {
            return $this->unmapped($account, FindingCode::InvalidValue, 'peran v1 tidak dikenal');
        }

        // Operator yang pernah mengusulkan atau menjadi anggota tetap bisa mengusulkan.
        if ($name === self::OPERATOR && $this->hasSubmitted($account)) {
            $roles[] = 'researcher';
        }

        return $roles;
    }

    private function hasSubmitted(UserAccount $account): bool
    {
        return $account->profile !== null && $this->directory->hasSubmitted($account->profile['id']);
    }

    /**
     * @return list<string>
     */
    private function unmapped(UserAccount $account, FindingCode $code, string $detail): array
    {
        $this->context->report->add(new Finding(MigrateUsers::NAME, $code, $account->row->table(), $account->row->id(), $detail));

        return [];
    }
}
