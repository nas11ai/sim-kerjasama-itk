<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alat migrasi data v1: peta id sumber ke target, dan arsip baris mentah v1 yang tidak
 * punya padanan di v2. Keduanya hanya dipakai alat migrasi, tanpa model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_id_maps', function (Blueprint $table) {
            $table->id();
            $table->string('source_table', 64);
            $table->unsignedBigInteger('source_id');
            $table->string('target_table', 64);
            $table->unsignedBigInteger('target_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['source_table', 'source_id', 'target_table']);
            $table->index(['target_table', 'target_id']);
        });

        Schema::create('legacy_records', function (Blueprint $table) {
            $table->id();
            $table->string('source_table', 64);
            $table->unsignedBigInteger('source_id');
            $table->jsonb('payload');

            $table->unique(['source_table', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_records');
        Schema::dropIfExists('legacy_id_maps');
    }
};
