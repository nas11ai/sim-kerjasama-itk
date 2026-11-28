<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

final class MissingSchemeLimits extends RuntimeException
{
    /**
     * @param  list<int>  $ids  id skema v1 aktif tanpa batas
     */
    public static function for(array $ids): self
    {
        $list = implode(', ', array_map(static fn (int $id): string => "#{$id}", $ids));

        return new self("schemes{$list}: batas skema aktif belum diisi di database/legacy/schemes.php");
    }
}
