<?php

/*
 * Tanggal periode v1 yang masih aktif, untuk migrasi data v1 (opsional). v1 hanya menggerbangi pengiriman
 * (close_time) dan akhir periode (last_progress_time). Tanpa entri di sini kalender periode aktif diturunkan dari
 * dump persis seperti v1 (App\LegacyMigration\Periods\PeriodCalendar, keputusan pemilik P9): Batas Pengiriman =
 * close_time, semua tenggat lain = last_progress_time, dan periodenya dicatat di laporan migrasi (derived_value).
 * Sesudah go-live tenggat digeser lewat Perpanjang Periode (BR-FE-27), bukan di berkas ini.
 *
 * Entri menimpa kalender turunan untuk satu periode (kunci = id periode v1). Nilai: 'YYYY-MM-DD HH:MM', jam dinding
 * Makassar. Entri yang diisi harus lengkap: kunci yang kosong menghentikan langkah `periode` dengan daftarnya.
 *
 *   25 => [
 *       'evaluation' => '2026-06-30 23:59',  // Batas Evaluasi pengajuan
 *       'revision' => '2026-07-15 23:59',    // Batas Revisi
 *       'output' => '2026-12-31 23:59',      // Batas Akhir (unggah luaran)
 *       'monev' => [                         // per siklus Laporan Monev; hanya bila tahap periodenya punya monev
 *           1 => ['submit' => '2026-09-30 23:59', 'evaluation' => '2026-10-15 23:59'],
 *           2 => ['submit' => '2026-12-15 23:59', 'evaluation' => '2026-12-31 23:59'],
 *       ],
 *   ],
 *
 * Urutan diperiksa seperti cek kesiapan v2 (BR-FE-36).
 */
return [];
