<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\LegacyRow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menulis peran langsung ke model_has_roles tanpa assignRole(), supaya tidak ada
 * event atau cache permission yang ikut jalan (ADR 0020 keputusan 2).
 */
final class RoleWriter
{
    /** @var array<string, int> */
    private array $roleIds = [];

    public function assign(int $userId, string $role): void
    {
        $row = [
            'role_id' => $this->roleId($role),
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $userId,
        ];
        if (DB::table('model_has_roles')->where($row)->exists()) {
            return;
        }
        DB::table('model_has_roles')->insert($row);
    }

    public function flush(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function roleId(string $role): int
    {
        if (isset($this->roleIds[$role])) {
            return $this->roleIds[$role];
        }
        $found = DB::table('roles')->where('name', $role)->first(['id']);
        if ($found === null) {
            throw MissingReferenceData::for('roles', $role);
        }

        return $this->roleIds[$role] = LegacyRow::of('roles', $found)->id();
    }
}
