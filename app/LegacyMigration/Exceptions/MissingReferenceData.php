<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

final class MissingReferenceData extends RuntimeException
{
    public static function for(string $table, string $what): self
    {
        return new self("{$table}: {$what} belum ada; jalankan ReferenceDataSeeder");
    }
}
