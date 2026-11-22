<?php

namespace App\LegacyMigration;

/**
 * Daftar langkah menurut urutan dependensi FK. MIG-1 belum punya langkah;
 * rencana berikutnya mengisinya.
 */
final class StepRegistry
{
    /**
     * @return list<Step>
     */
    public function steps(): array
    {
        return [];
    }
}
