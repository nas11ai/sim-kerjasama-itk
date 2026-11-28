<?php

/*
 * Tanggal monev periode v1 yang masih aktif, untuk migrasi data v1. v1 hanya
 * menyimpan Batas Pengiriman (close_time, ditulis di komentar); pemilik mengisi
 * sisanya untuk setiap periode AKTIF (kunci = id periode v1). Nilai: 'YYYY-MM-DD HH:MM',
 * jam dinding Makassar, atau null bila belum diisi.
 *
 *   evaluation   Batas Evaluasi pengajuan
 *   revision     Batas Revisi
 *   output       Batas Akhir (unggah luaran)
 *   monev        per siklus Laporan Monev: submit (Batas Laporan) dan evaluation (Batas Evaluasi);
 *                banyaknya siklus mengikuti tahap yang tertaut ke periode, jadi periode
 *                tanpa monev tidak punya kunci ini
 *
 * Semua nilai null membuat langkah `periode` berhenti dengan daftar id dan kunci
 * yang masih kosong. Periode tidak aktif tidak dicatat di sini: tanggalnya diturunkan.
 */
return [
    24 => [ // Batch 1 2026 Kemitraan; Batas Pengiriman 2026-04-30 00:00
        'evaluation' => null, 'revision' => null, 'output' => null,
        'monev' => [
            1 => ['submit' => null, 'evaluation' => null],
            2 => ['submit' => null, 'evaluation' => null],
        ],
    ],
    25 => [ // 2026 - All Skema PPM; Batas Pengiriman 2026-04-14 12:00
        'evaluation' => null, 'revision' => null, 'output' => null,
        'monev' => [
            1 => ['submit' => null, 'evaluation' => null],
            2 => ['submit' => null, 'evaluation' => null],
        ],
    ],
    27 => [ // 2026 - Skema Mandiri; Batas Pengiriman 2026-12-31 23:59
        'evaluation' => null, 'revision' => null, 'output' => null,
        'monev' => [
            1 => ['submit' => null, 'evaluation' => null],
            2 => ['submit' => null, 'evaluation' => null],
        ],
    ],
    28 => [ // 2026 - Pascasarjana; Batas Pengiriman 2026-12-31 23:59
        'evaluation' => null, 'revision' => null, 'output' => null,
        'monev' => [
            1 => ['submit' => null, 'evaluation' => null],
            2 => ['submit' => null, 'evaluation' => null],
        ],
    ],
    29 => [ // 2026; Batas Pengiriman 2026-10-30 23:59
        'evaluation' => null, 'revision' => null, 'output' => null,
    ],
    32 => [ // Batch 2 2026; Batas Pengiriman 2026-11-30 23:59
        'evaluation' => null, 'revision' => null, 'output' => null,
        'monev' => [
            1 => ['submit' => null, 'evaluation' => null],
            2 => ['submit' => null, 'evaluation' => null],
        ],
    ],
];
