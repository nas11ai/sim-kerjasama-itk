<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manifest file v1 yang disalin ke disk privat v2: satu baris per kolom sumber yang
 * merujuk file, apa pun hasilnya (copied, missing, rejected). Hanya dipakai alat migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_files', function (Blueprint $table) {
            $table->id();
            $table->string('source_table', 64);
            $table->unsignedBigInteger('source_id');
            $table->string('source_column', 64);
            $table->text('source_path');
            $table->text('target_path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('status', 16);
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['source_table', 'source_id', 'source_column']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_files');
    }
};
