<?php

namespace App\LegacyMigration\Files;

/**
 * Jalur file v1 yang sah: `private/...` (disk privat v1, nama aman) atau `books/<waktu>_<nama asli>` (disk public v1,
 * nama bebas, B33). Buku dibaca dari `<root>/public/books/` dan disimpan dengan nama aman berawalan id baris.
 */
final readonly class LegacyPath
{
    private const PRIVATE = '#\Aprivate/(?:[A-Za-z0-9._-]+/)*[A-Za-z0-9._-]+\z#';

    /** Satu segmen nama, tanpa pemisah, karakter kontrol, maupun UTF-8 rusak (`u` menolaknya). */
    private const BOOK = '#\Abooks/([^/\x00-\x1F\x7F]+)\z#u';

    private const MAX_SAFE_NAME = 150;

    private function __construct(public string $source, public string $target) {}

    /**
     * Null bila bentuk jalurnya tidak sah; $source relatif ke akar salinan storage, $target berawalan $prefix.
     */
    public static function resolve(string $path, int $rowId, string $prefix): ?self
    {
        if (preg_match(self::PRIVATE, $path) === 1 && array_intersect(explode('/', $path), ['.', '..']) === []) {
            return new self($path, $prefix.substr($path, strlen('private/')));
        }
        if (preg_match(self::BOOK, $path, $match) !== 1 || in_array($match[1], ['.', '..'], true)) {
            return null;
        }

        return new self('public/'.$path, $prefix.'books/'.$rowId.'-'.self::safeName($match[1]));
    }

    /**
     * Awalan id baris menjaga keunikan walau dua nama asli dibersihkan menjadi sama.
     */
    private static function safeName(string $name): string
    {
        $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(pathinfo($name, PATHINFO_EXTENSION))) ?? '';
        $stem = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($name, PATHINFO_FILENAME)) ?? '', '.');
        $stem = substr($stem === '' ? 'file' : $stem, 0, self::MAX_SAFE_NAME);

        return $extension === '' ? $stem : "{$stem}.{$extension}";
    }
}
