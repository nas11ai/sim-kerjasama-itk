<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

final class MissingSchemeLimits extends RuntimeException
{
    /**
     * @param  list<int>  $ids  id skema v1 aktif tanpa batas pemilik dan tanpa bukti di v1
     */
    public static function for(array $ids): self
    {
        $list = implode(', ', array_map(static fn (int $id): string => "#{$id}", $ids));

        return new self("schemes{$list}: skema aktif tanpa pengajuan maupun kategori v1 untuk menurunkan batasnya; isi di database/legacy/schemes.php");
    }
}
