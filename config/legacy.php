<?php

// Migrasi data v1 (app/LegacyMigration).
return [
    // Direktori yang memuat private/ v1 (salinan rsync, dipasang hanya-baca). Kosong = belum diatur.
    'storage_path' => env('LEGACY_STORAGE_PATH') ?: null,
];
