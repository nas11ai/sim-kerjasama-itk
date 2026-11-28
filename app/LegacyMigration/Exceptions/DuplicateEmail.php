<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan hanya menyebut id pengguna, tidak pernah nilai email.
 */
final class DuplicateEmail extends RuntimeException
{
    /**
     * @param  list<int>  $userIds
     */
    public static function for(array $userIds): self
    {
        sort($userIds);
        $ids = implode(', ', array_map(static fn (int $id): string => '#'.$id, $userIds));

        return new self("users{$ids}: email sama setelah dikecilkan; putuskan di database/legacy/rules.php");
    }
}
