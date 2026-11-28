<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\Exceptions\DuplicateNidn;

/**
 * Hasil membaca seluruh user_profiles v1: profil yang bisa dimigrasi, jumlah baris sumber, dan
 * id user v1 yang punya baris profil (termasuk yang dilewati aturan).
 */
final class ProfileScan
{
    public int $sourceRows = 0;

    /** @var list<MappedProfile> */
    public array $mapped = [];

    /** @var array<int, true> */
    public array $profiledUsers = [];

    /**
     * Dilempar sebelum insert apa pun supaya tidak ada profil setengah jadi.
     */
    public function assertNoDuplicateNidn(): void
    {
        $holders = [];
        foreach ($this->mapped as $profile) {
            if ($profile->nidn !== null) {
                $holders[$profile->nidn][] = $profile->row->id();
            }
        }

        $shared = [];
        foreach ($holders as $ids) {
            if (count($ids) > 1) {
                array_push($shared, ...$ids);
            }
        }
        if ($shared !== []) {
            throw DuplicateNidn::for($shared);
        }
    }
}
