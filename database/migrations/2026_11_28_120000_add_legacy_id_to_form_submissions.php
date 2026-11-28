<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            // id pengajuan di SIMPAS v1; hanya terisi pada baris hasil migrasi.
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
        });

        // BR-SM-01 — ADR 0020 butir 4: pengajuan v1 ditulis dalam keadaan
        // akhirnya dan v1 pernah mengizinkan lebih dari satu pengajuan aktif
        // per (peneliti, periode, skema). Index mengecualikan baris ber-
        // legacy_id supaya migrasi tidak gagal; pengajuan baru tetap kena
        // aturan penuh lewat penjaga di SubmitFormSubmission.
        DB::statement('DROP INDEX IF EXISTS one_active_submission_per_period_scheme');
        DB::statement("
            CREATE UNIQUE INDEX one_active_submission_per_period_scheme
            ON form_submissions (submitted_by, submission_period_id, scheme_id)
            WHERE parent_submission_id IS NULL
              AND is_submitted = true
              AND status NOT IN ('rejected', 'withdrawn')
              AND legacy_id IS NULL
        ");
    }

    public function down(): void
    {
        // Hanya bisa sebelum legacy:migrate: duplikat aktif v1 melanggar index lama.
        DB::statement('DROP INDEX IF EXISTS one_active_submission_per_period_scheme');
        DB::statement("
            CREATE UNIQUE INDEX one_active_submission_per_period_scheme
            ON form_submissions (submitted_by, submission_period_id, scheme_id)
            WHERE parent_submission_id IS NULL
              AND is_submitted = true
              AND status NOT IN ('rejected', 'withdrawn')
        ");

        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->dropColumn('legacy_id');
        });
    }
};
