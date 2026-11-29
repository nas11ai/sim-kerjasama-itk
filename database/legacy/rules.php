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
    'fix' => [
        // BR-IAM-02, keputusan pemilik P2 (2026-11-29): tiga NIDN dipakai dua profil milik orang yang sama
        // (nama, NIP, atau SINTA sama). NIDN tetap pada akun yang terakhir dipakai login (#10, #74, #142);
        // duplikatnya dikosongkan. Akun duplikat tetap dimigrasikan apa adanya.
        'user_profiles' => [
            98 => ['nidn' => null],
            139 => ['nidn' => null],
            212 => ['nidn' => null],
        ],
    ],
];
