<?php

namespace App\LegacyMigration;

/**
 * Tabel teknis Laravel v1: bukan data domain, tidak dimigrasikan.
 */
final class LegacyTables
{
    public const TECHNICAL = [
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
        'migrations',
    ];
}
