<?php

namespace App\LegacyMigration\Exceptions;

use RuntimeException;

/**
 * Pesan hanya menyebut id profil, tidak pernah nilai NIDN.
 */
final class DuplicateNidn extends RuntimeException
{
    /**
     * @param  list<int>  $profileIds
     */
    public static function for(array $profileIds): self
    {
        sort($profileIds);
        $ids = implode(', ', array_map(static fn (int $id): string => '#'.$id, $profileIds));

        return new self("user_profiles{$ids}: NIDN ganda; putuskan di database/legacy/rules.php");
    }
}
