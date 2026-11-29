<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B32 — BR-RO-02 membandingkan golongan jenis pengajuan, bukan namanya. `kind` tidak unik: beberapa jenis
 * (Penelitian, Penelitian Kemitraan) bergolongan sama. Baris yang sudah ada diisi menurut nama yang dipakai seeder
 * dan test; jenis lain dibiarkan kosong (tanpa golongan, jadi tipe luaran yang dibatasi tidak ditawarkan).
 *
 * B28 — nama PKS bawaan memuat tanda pisah panjang; hanya diganti bila Admin belum mengubahnya.
 */
return new class extends Migration
{
    private const KINDS = [
        'research' => ['Penelitian', 'Research'],
        'community_service' => ['Pengabdian', 'Pengabdian kepada Masyarakat', 'CommunityService'],
    ];

    private const LEGACY_RESTRICTIONS = ['Research' => 'research', 'CommunityService' => 'community_service'];

    private const PKS_NAMES = ['PKS — Perjanjian Kerja Sama', 'PKS (Perjanjian Kerja Sama)'];

    public function up(): void
    {
        Schema::table('submission_types', function (Blueprint $table) {
            $table->string('kind', 32)->nullable()->after('name')->index();
        });

        foreach (self::KINDS as $kind => $names) {
            DB::table('submission_types')->whereIn('name', $names)->update(['kind' => $kind]);
        }
        foreach (self::LEGACY_RESTRICTIONS as $old => $new) {
            DB::table('output_type_definitions')->where('submission_type', $old)->update(['submission_type' => $new]);
        }
        DB::table('output_type_definitions')->where('code', 'pks')->where('name', self::PKS_NAMES[0])->update(['name' => self::PKS_NAMES[1]]);
    }

    public function down(): void
    {
        DB::table('output_type_definitions')->where('code', 'pks')->where('name', self::PKS_NAMES[1])->update(['name' => self::PKS_NAMES[0]]);
        foreach (self::LEGACY_RESTRICTIONS as $old => $new) {
            DB::table('output_type_definitions')->where('submission_type', $new)->update(['submission_type' => $old]);
        }

        Schema::table('submission_types', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
