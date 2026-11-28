<?php

namespace Database\Seeders;

use App\Models\TechnologyReadinessLevel;
use Illuminate\Database\Seeder;

/**
 * Acuan baku TKT 1-9 yang tidak punya jalur buat di aplikasi (catatan B25), jadi ditulis langsung.
 * Ditampilkan "TKT n: nama". `firstOrCreate`: nama yang sudah disunting tidak ditimpa.
 */
class TechnologyReadinessLevelSeeder extends Seeder
{
    /** @var array<int, string> */
    public const LEVELS = [
        1 => 'Prinsip Dasar', 2 => 'Formulasi Konsep', 3 => 'Pembuktian Konsep', 4 => 'Validasi Lab',
        5 => 'Validasi Lingkungan Relevan', 6 => 'Demonstrasi Prototipe', 7 => 'Demonstrasi Lingkungan Nyata',
        8 => 'Sistem Lengkap Teruji', 9 => 'Sistem Terbukti Beroperasi',
    ];

    public function run(): void
    {
        foreach (self::LEVELS as $level => $name) {
            TechnologyReadinessLevel::query()->firstOrCreate(['level' => $level], ['name' => $name]);
        }
    }
}
