<?php

namespace App\LegacyMigration\Exceptions;

use InvalidArgumentException;

final class UnknownStep extends InvalidArgumentException
{
    public static function named(string $name): self
    {
        return new self("Langkah tidak dikenal: {$name}");
    }
}
