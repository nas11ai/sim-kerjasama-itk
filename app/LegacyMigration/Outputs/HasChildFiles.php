<?php

namespace App\LegacyMigration\Outputs;

/**
 * Luaran v1 yang filenya ada di tabel anak (satu luaran, banyak file).
 */
interface HasChildFiles extends OutputMapper
{
    public function fileTable(): string;

    /** Kolom tabel file yang menunjuk luaran induknya. */
    public function fileParentColumn(): string;
}
