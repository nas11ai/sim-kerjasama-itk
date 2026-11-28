<?php

namespace App\LegacyMigration\Exceptions;

use InvalidArgumentException;

final class DuplicateStepName extends InvalidArgumentException
{
    public static function named(string $name): self
    {
        return new self("Nama langkah ganda: {$name}");
    }
}
