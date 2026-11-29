<?php

/*
 * Batas skema untuk migrasi data v1 (opsional). v1 tidak menyimpan batas dana dan durasi, jadi tanpa entri di sini
 * batas diturunkan dari dump saat migrasi (App\LegacyMigration\Schemes\DerivedSchemeLimits, keputusan pemilik P1):
 *
 *   max_budget      dana terbesar yang pernah diajukan di skema itu; skema aktif tanpa pengajuan memakai plafon
 *                   terbesar jenis pengajuannya
 *   max_members     `jumlah_anggota` kategori v1 terbaru yang memuat skema, selain itu anggota terbanyak pengajuannya
 *   duration_months 12
 *
 * Setiap nilai turunan dicatat di laporan migrasi (derived_value). Isi entri hanya untuk menimpa nilai turunan
 * (kunci = id skema v1; nama di komentar hanya penanda):
 *
 *   34 => ['max_budget' => 20000000, 'max_members' => 5, 'duration_months' => 12], // Riset Dosen Pemula (RDP)
 *
 *   max_budget      rupiah utuh, bilangan bulat > 0
 *   max_members     jumlah anggota tim AKTIF yang dihitung AddResearchMember::guardCapacity();
 *                   0 berarti tidak dibatasi (Scheme::memberLimit())
 *   duration_months bulan, bilangan bulat > 0
 *
 * Sesudah go-live batas skema diubah lewat Konfigurasi Skema, bukan di berkas ini.
 */
return [];
