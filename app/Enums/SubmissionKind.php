<?php

namespace App\Enums;

/**
 * Golongan jenis pengajuan (DDD: SubmissionType = Research / CommunityService). Nama jenis pengajuan bebas
 * ("Penelitian Kemitraan", "Pengabdian"), golongannya tidak: BR-RO-02 membaca golongan, bukan nama (B32).
 */
enum SubmissionKind: string
{
    case Research = 'research';
    case CommunityService = 'community_service';

    public function label(): string
    {
        return match ($this) {
            self::Research => 'Penelitian',
            self::CommunityService => 'Pengabdian kepada Masyarakat',
        };
    }
}
