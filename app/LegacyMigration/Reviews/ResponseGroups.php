<?php

namespace App\LegacyMigration\Reviews;

use Carbon\CarbonImmutable;

/**
 * Lembar satu kursi per versi Form Evaluasi. BR-REV-19 — lembar versi lama menjadi riwayat: superseded_at-nya waktu
 * lembar versi sesudahnya dibuat, sehingga hanya lembar terakhir yang berlaku.
 */
final class ResponseGroups
{
    /**
     * @param  array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable}>  $byVersion  id versi =>
     * @return list<array{version: int, created: CarbonImmutable, submitted: CarbonImmutable, superseded: ?CarbonImmutable}> urut nomor versi
     */
    public static function split(array $byVersion): array
    {
        uasort($byVersion, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);
        $groups = [];
        foreach ($byVersion as $version => $group) {
            $groups[] = ['version' => $version, 'created' => $group['first'], 'submitted' => $group['last'], 'superseded' => null];
        }
        foreach ($groups as $index => $group) {
            if (isset($groups[$index + 1])) {
                $groups[$index]['superseded'] = $groups[$index + 1]['created'];
            }
        }

        return $groups;
    }
}
