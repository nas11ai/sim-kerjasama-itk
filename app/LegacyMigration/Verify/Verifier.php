<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\FailureDescription;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menjalankan setiap pemeriksaan berurutan. Pemeriksaan yang melempar dicatat sebagai kegagalan atas namanya,
 * lalu pemeriksaan berikutnya tetap jalan supaya satu laporan memuat semuanya.
 */
final readonly class Verifier
{
    public function __construct(private VerifyChecks $checks) {}

    public function run(VerifyContext $c): void
    {
        foreach ($this->checks->all() as $check) {
            try {
                // B38 — galat SQL satu pemeriksaan tidak membatalkan transaksi berikutnya (di dalam transaksi luar,
                // misalnya test, ini savepoint). Di tingkat atas READ ONLY: legacy:verify tidak pernah menulis database.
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
