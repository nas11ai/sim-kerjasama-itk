# Migrasi Data v1 → v2: Peta Rencana

**Desain:** [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) (disetujui pemilik 2026-11-22)

Migrasi dipecah menjadi lima rencana. Urutannya mengikuti urutan langkah desain §6.2. Tiap
rencana menghasilkan perangkat lunak yang bisa diuji sendiri, dan menjadi dasar rencana
berikutnya. Rencana berikutnya ditulis **setelah** rencana sebelumnya selesai, karena laporan
profil data dari MIG-1 menentukan pemetaan rinci di MIG-2 s.d. MIG-4 (desain §6.4: "builder
menyempurnakannya setelah profil data").

| Rencana | Isi | Selesai bila |
| --- | --- | --- |
| **MIG-1** Fondasi & profil data ([rencana](2026-11-23-mig1-fondasi-profil-data.md)) | Koneksi `legacy`, lingkungan MariaDB + runner, `LegacyRow`, `legacy_id_maps`, `legacy_records`, `RuleBook`, laporan, runner + `legacy:migrate` (tanpa langkah), `legacy:profile`, ADR 0020 | `legacy:profile` jalan di dump asli dan laporannya bisa dibaca pemilik |
| **MIG-2** Data acuan, identitas, file ([rencana](2026-11-28-mig2-identitas-acuan-file.md)) **selesai** (latihan 2026-11-28, sisa tugas pemilik di catatan terpusat) | Seeder acuan tanpa akun dummy; langkah 1–2 (organisasi, komponen RAB, skema, TKT, user, profil, reviewer); infrastruktur file (rsync, awalan `legacy/`, manifest SHA-256, cek file hilang, avatar). Fokus riset dan jenis luaran pindah ke MIG-3: keduanya hanya dipakai pengajuan, dan fokus riset v1 tidak punya tabel padanan di v2 (Keputusan builder 9) | User v1 login di v2 dengan password lama |
| **MIG-3** Form v1, periode, pengajuan ([rencana](2026-11-28-mig3-form-periode-pengajuan.md)) **selesai** (latihan 2026-11-28, sisa tugas pemilik P9 dan P10) | `form_submissions.legacy_id` + index BR-SM-01; Form versi v1 per jenis pengajuan; periode + berkas tanggal monev; langkah 5 (pengajuan, anggota, mahasiswa, mitra, RAB, target luaran, file proposal/lampiran) | Pengajuan v1 tampil di v2 dengan isian dan file lengkap. Catatan: penyalinan proposal dan durasinya belum dilatih pada storage v1 asli (latihan memakai storage kosong: 1.813 `missing_file`, P4); penyalinan berjalan di dalam transaksi langkah `pengajuan` |
| **MIG-4** Review & monev ([rencana](2026-11-28-mig4-review-monev.md)) **selesai** (latihan 2026-11-29, sisa tugas pemilik P11) | Form Evaluasi v1; penugasan reviewer, penilaian, revisi, perbaikan; monev anak + Hasil Monev; daftar tindak lanjut operator | Reviewer melihat penilaiannya; monev berjalan di periode aktif. Catatan: putaran review berjalan ditulis migrasi (keputusan builder 1, menyimpang dari desain §5 butir 9); file catatan, perbaikan, dan laporan monev belum dilatih pada storage v1 asli (P4) |
| **MIG-5** Luaran, pengumuman, audit, pemeriksaan, hari pindah ([rencana](2026-11-29-mig5-luaran-pengumuman-audit-pemeriksaan.md)) **selesai kode** (latihan lokal 2026-11-29: `legacy:verify` keluar 1 karena 2 pertemuan v1 tanpa tahun, B34; latihan staging menunggu P13, sisa tugas pemilik P12 dan P14) | Langkah 8–10 (`luaran`, `pengumuman`, `aktivitas`); `legacy:verify` (rekonsiliasi dan pemeriksa invarian); skrip latihan staging; runbook hari pindah | Latihan penuh di staging bersih, durasi terukur. Catatan: latihan lokal pada storage kosong, `legacy:migrate` 57 detik dan `legacy:verify` 17 detik; file luaran dan lampiran belum dilatih pada storage v1 asli (P4); file buku menunggu B33 |
