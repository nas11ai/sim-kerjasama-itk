<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Acuan produksi tanpa akun dummy: menyiapkan database v2 kosong sebelum `legacy:migrate`.
 *
 * PermissionSeeder owns the Spatie catalog + DDD role matrix (#177/#178/#179).
 * OrganizationSeeder seeds the ITK org tree. Both must remain in this list.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            FieldTypeSeeder::class,
            BudgetComponentSeeder::class,
            FormTypeSeeder::class,
            FacultySeeder::class,
            StudyProgramSeeder::class,
            OrganizationSeeder::class,
            PhaseTypeSeeder::class,
            // W140 — spesifikasi isi enam tipe luaran.
            OutputTypeDefinitionSeeder::class,
            NotificationChannelSeeder::class,
            TechnologyReadinessLevelSeeder::class,
        ]);
    }
}
