<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\FailureDescription;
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
                $check->run($c);
            } catch (Throwable $e) {
                $c->report->fail($check->name(), FailureDescription::of($e));
            }
        }
    }
}
