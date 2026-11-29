<?php

// B32 + B28 — migration golongan jenis pengajuan mengisi baris dev/staging yang sudah ada, dan mengganti nama PKS
// bawaan yang memuat tanda pisah panjang tanpa menimpa nama pilihan Admin.

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function submissionKindMigration(): object
{
    return require database_path('migrations/2026_11_29_120000_add_kind_to_submission_types.php');
}

it('[B32] fills the kind of known submission types and renames the stored restriction', function () {
    submissionKindMigration()->down();
    foreach (['Penelitian', 'Pengabdian kepada Masyarakat', 'BIMA'] as $name) {
        DB::table('submission_types')->insert(['name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('output_type_definitions')->insert([
        ['code' => 'pks', 'name' => 'PKS — Perjanjian Kerja Sama', 'is_active' => true, 'requires_files' => false, 'submission_type' => 'CommunityService', 'created_at' => now(), 'updated_at' => now()],
        ['code' => 'lain', 'name' => 'Lain', 'is_active' => true, 'requires_files' => false, 'submission_type' => 'Research', 'created_at' => now(), 'updated_at' => now()],
    ]);

    submissionKindMigration()->up();

    expect(DB::table('submission_types')->orderBy('name')->pluck('kind', 'name')->all())
        ->toBe(['BIMA' => null, 'Penelitian' => 'research', 'Pengabdian kepada Masyarakat' => 'community_service'])
        ->and(DB::table('output_type_definitions')->orderBy('code')->pluck('submission_type', 'code')->all())
        ->toBe(['lain' => 'research', 'pks' => 'community_service'])
        ->and(DB::table('output_type_definitions')->where('code', 'pks')->value('name'))->toBe('PKS (Perjanjian Kerja Sama)');
});

it('[B28] keeps a PKS name the admin already changed', function () {
    submissionKindMigration()->down();
    DB::table('output_type_definitions')->insert(['code' => 'pks', 'name' => 'Perjanjian Kerja Sama', 'is_active' => true, 'requires_files' => false, 'submission_type' => 'CommunityService', 'created_at' => now(), 'updated_at' => now()]);

    submissionKindMigration()->up();

    expect(DB::table('output_type_definitions')->where('code', 'pks')->value('name'))->toBe('Perjanjian Kerja Sama')
        ->and(Schema::hasColumn('submission_types', 'kind'))->toBeTrue();
});
