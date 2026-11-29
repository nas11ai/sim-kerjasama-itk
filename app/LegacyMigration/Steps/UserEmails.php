<?php

namespace App\LegacyMigration\Steps;

/**
 * Email v2 selalu huruf kecil (v1 mencocokkan login tanpa membedakan huruf besar, PostgreSQL membedakan).
 * Mencatat siapa memakai email apa supaya dua pengguna v1 yang bertabrakan setelah dikecilkan
 * dilaporkan bersama, bukan satu per satu.
 */
final class UserEmails
{
    /** @var array<string, list<int>> */
    private array $owners = [];

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @return bool false bila email ini sudah dipakai pengguna v1 lain
     */
    public function claim(string $normalized, int $userId): bool
    {
        $this->owners[$normalized][] = $userId;

        return count($this->owners[$normalized]) === 1;
    }

    /**
     * @return list<int>
     */
    public function collidingIds(): array
    {
        $ids = [];
        foreach ($this->owners as $owners) {
            if (count($owners) > 1) {
                array_push($ids, ...$owners);
            }
        }

        return $ids;
    }
}
