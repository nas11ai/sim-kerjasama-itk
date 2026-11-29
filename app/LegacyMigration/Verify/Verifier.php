<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\FailureDescription;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menjalankan setiap pemeriksaan berurutan. Pemeriksaan yang melempar dicatat sebagai kegagalan atas namanya,
 * lalu pemeriksaan berikutnya tetap jalan supaya satu laporan memuat semuanya.
 *
 * B38 — tiap pemeriksaan di transaksinya sendiri: galat SQL satu pemeriksaan tidak membatalkan transaksi pemeriksaan
 * berikutnya (di dalam transaksi luar, misalnya test, ini menjadi savepoint). Di tingkat atas transaksinya READ ONLY:
 * legacy:verify tidak pernah menulis database.
 */
final readonly class Verifier
{
    public function __construct(private VerifyChecks $checks) {}

    public function run(VerifyContext $c): void
    {
        foreach ($this->checks->all() as $check) {
            try {
                DB::transaction(static function () use ($check, $c): void {
                    if (DB::transactionLevel() === 1) {
                        DB::statement('SET TRANSACTION READ ONLY');
                    }
                    $check->run($c);
                });
            } catch (Throwable $e) {
                $c->report->fail($check->name(), FailureDescription::of($e));
            }
        }
    }
}
