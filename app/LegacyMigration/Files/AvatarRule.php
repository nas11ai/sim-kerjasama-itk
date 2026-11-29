<?php

namespace App\LegacyMigration\Files;

use finfo;

/**
 * Sama dengan ProfilePhotoRequest::photoRule(): JPG atau PNG, isinya benar gambar, paling besar 2 MB.
 */
final class AvatarRule implements FileRule
{
    private const EXTENSIONS = ['jpg', 'jpeg', 'png'];

    private const MIMES = ['image/jpeg', 'image/png'];

    private const MAX_BYTES = 2048 * 1024;

    public function rejection(string $extension, int $bytes, string $absolutePath): ?string
    {
        if (!in_array($extension, self::EXTENSIONS, true)) {
            return 'ekstensi tidak diizinkan';
        }
        if (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($absolutePath), self::MIMES, true)) {
            return 'isi bukan gambar JPG/PNG';
        }
        if ($bytes > self::MAX_BYTES) {
            return 'lebih dari 2 MB';
        }

        return null;
    }
}
