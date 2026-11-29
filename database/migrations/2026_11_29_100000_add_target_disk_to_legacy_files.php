<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mencatat disk tujuan setiap salinan file v1: lampiran pengumuman masuk disk publik,
 * yang lain disk privat. Hanya dipakai alat migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legacy_files', function (Blueprint $table) {
            $table->string('target_disk', 32)->default('local');
        });
    }

    public function down(): void
    {
        Schema::table('legacy_files', function (Blueprint $table) {
            $table->dropColumn('target_disk');
        });
    }
};
