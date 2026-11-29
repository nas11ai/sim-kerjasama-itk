<?php

namespace App\LegacyMigration\Profile;

/** Kolom `{table}.{column}` yang menunjuk `{parent}.id`. */
final readonly class ParentReference
{
    public function __construct(
        public string $table,
        public string $column,
        public string $parent,
    ) {}

    /** Mis. "user_profile_id → user_profiles"; detail temuan dan catatan "Tidak diperiksa". */
    public function label(): string
    {
        return "{$this->column} → {$this->parent}";
    }
}
