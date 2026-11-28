<?php

// MIG-2: acuan produksi tanpa akun dummy, dipakai menyiapkan database v2 kosong sebelum legacy:migrate.

use App\Models\Organization;
use App\Models\TechnologyReadinessLevel;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Spatie\Permission\Models\Role;

it('seeds reference data without any account', function () {
    $this->seed(ReferenceDataSeeder::class);

    expect(User::count())->toBe(0)
        ->and(TechnologyReadinessLevel::orderBy('level')->pluck('level')->all())->toBe(range(1, 9))
        ->and(Role::whereIn('name', ['researcher', 'operator', 'admin', 'reviewer_internal'])->count())->toBe(4)
        ->and(Organization::where('type', 'institution')->count())->toBe(1);
});

it('is idempotent', function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->seed(ReferenceDataSeeder::class);

    expect(TechnologyReadinessLevel::count())->toBe(9);
});
