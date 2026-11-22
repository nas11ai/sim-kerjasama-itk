<?php

/*
 * Aturan per baris untuk migrasi data v1. Berkas ini ikut repo, jadi TIDAK
 * BOLEH memuat nilai literal (data pribadi). Hanya dua jenis keputusan:
 *
 *   'skip' => ['tabel' => [id => 'alasan tanpa data pribadi']]
 *   'fix'  => ['tabel' => [id => ['kolom_tujuan' => ['from' => 'kolom_asal'] | null]]]
 *
 * 'from' memindah nilai dari kolom lain pada baris asli; null mengosongkan kolom.
 */
return [
    'skip' => [],
    'fix' => [],
];
