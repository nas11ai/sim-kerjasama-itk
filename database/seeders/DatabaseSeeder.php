<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database: acuan produksi, lalu akun dummy (hanya untuk dev/QA).
     */
    public function run(): void
    {
        $this->call([
            ReferenceDataSeeder::class,
            DummyUserSeeder::class,
        ]);
    }
}
