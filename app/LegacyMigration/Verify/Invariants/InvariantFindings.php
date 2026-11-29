<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Verify\VerifyContext;

/**
 * Menulis temuan satu pemeriksaan invarian: pelanggaran (verify keluar 1) atau pengecualian yang diterima
 * (keputusan builder MIG-5 butir 9). Detail diawali kode BR/ADR dan hanya memuat tabel, kolom, id, kode.
 */
final readonly class InvariantFindings
{
    public function __construct(
        private VerifyContext $c,
        private string $step,
    ) {}

    public function violation(string $table, int $id, string $detail): void
    {
        $this->c->report->add(new Finding($this->step, FindingCode::InvariantViolation, $table, $id, $detail));
    }

    public function accepted(string $table, int $id, string $detail): void
    {
        $this->c->report->add(new Finding($this->step, FindingCode::AcceptedException, $table, $id, $detail));
    }
}
