<?php

namespace App\LegacyMigration\Schemes;

use App\Enums\SubmissionKind;

/**
 * B32 — golongan jenis pengajuan v1 dari namanya, di satu tempat. v1 tidak menyimpan golongan; namanya selalu
 * diawali kata golongannya ("Penelitian Kemitraan", "Pengmas Kemitraan 2026"). Nama lain ("BIMA", yang memuat
 * penelitian maupun pengabdian) tidak ditebak: null, dan langkahnya melaporkan.
 */
final class SubmissionKinds
{
    private const PREFIXES = [
        'penelitian' => SubmissionKind::Research,
        'riset' => SubmissionKind::Research,
        'pengabdian' => SubmissionKind::CommunityService,
        'pengmas' => SubmissionKind::CommunityService,
        'abdimas' => SubmissionKind::CommunityService,
    ];

    public static function fromV1Name(string $name): ?SubmissionKind
    {
        $normalized = mb_strtolower(trim($name));
        foreach (self::PREFIXES as $prefix => $kind) {
            if ($normalized === $prefix || str_starts_with($normalized, $prefix.' ')) {
                return $kind;
            }
        }

        return null;
    }
}
