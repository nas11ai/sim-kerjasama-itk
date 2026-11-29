# Keputusan & Tugas Pemilik

Satu-satunya tempat untuk hal yang **hanya bisa diputuskan atau dikerjakan pemilik**. Semua
dijawab sekaligus di **run terakhir** (sebelum latihan resmi migrasi dan hari pindah), bukan di
tengah pekerjaan.

**Aturan pakai (untuk builder dan agent):**

- Butuh keputusan pemilik saat bekerja → tulis di sini, lalu **lanjutkan** memakai rekomendasi atau
  nilai sementara yang tidak di-commit. Jangan berhenti menunggu jawaban.
- Setiap butir memuat: apa yang diputuskan, kenapa perlu, rekomendasi, **cara menjawab** (berkas atau
  perintah yang diisi), dan batas waktunya.
- Butir yang sudah dijawab dipindah ke **Selesai** beserta jawabannya dan commit-nya. Butir tidak
  dihapus diam-diam.
- Temuan teknis yang bisa diperbaiki builder tetap di
  [`2026-11-11-fase-reuse-catatan-bug.md`](2026-11-11-fase-reuse-catatan-bug.md), bukan di sini.

## Perlu dijawab di run terakhir

Semua keputusan migrasi sudah dijawab (2026-11-29, didelegasikan pemilik: "aku percayakan padamu"; lihat **Selesai**). Yang
tersisa hanya pekerjaan fisik yang butuh akses server v1, staging, atau akun nyata.

| ID | Apa | Rekomendasi | Cara menjawab | Batas |
| --- | --- | --- | --- | --- |
| P4 | **Salinan storage v1.** Tanpa salinan, file v1 (foto profil, proposal, bukti luaran, buku, lampiran) tercatat `missing_file`. | Ambil bersama dump, dengan prosedur yang sama dengan hari pindah. | Empat perintah di `docker/legacy-migration/README.md` bagian **Mengambil data v1** (dump, `private/`, `public/books/`). Simpan di luar repo. | Sebelum P13 |
| P5 | **Cek login manual** dengan satu akun nyata dan password lamanya di v2 hasil migrasi. Test otomatis membuktikan hash v1 diterima; akun asli belum dicoba. | Lakukan saat P13 lewat URL bypass yang dicetak skrip. | Login, buka satu pengajuan dan satu luaran, lalu tulis hasilnya di sini. | Saat P13 |
| P13 | **Latihan resmi di staging** dengan dump terbaru dan salinan storage (P4), termasuk persetujuan menaruh data asli di staging (Basic Auth, `MAIL_MAILER=log`). Latihan lokal 2026-11-29 tanpa nilai sementara bersih: migrate 62 detik, verify 21 detik, kode keluar 0. | Staging di balik Basic Auth dengan `MAIL_MAILER=log`; buang data asli sesudahnya (runbook bagian D). `.env` staging wajib `APP_NAME=SIMPAS` (skrip menolak jalan tanpa itu). | Runbook [`docs/runbook/hari-pindah-migrasi-v1.md`](../runbook/hari-pindah-migrasi-v1.md) bagian B; tulis mesin, durasi per tahap, dan kode keluar `legacy:verify` di sini. | Sebelum hari pindah |
| P14 | **Hari pindah.** Tanggal, pengumuman ke pengguna, siapa mengambil dump dan rsync di server v1, alamat v1 read-only, dan apakah produksi memakai tata letak compose staging. | Sesudah P13 bersih. Periode #27 dan #28 masih menerima pengajuan sampai 31 Des 2026: pilih tanggal yang tidak memotong tenggat itu (mis. awal Januari 2027), atau umumkan bahwa pengajuan yang belum dikirim harus dikirim ulang di v2. Umumkan paling lambat satu minggu sebelumnya. | Tulis kelima jawaban di sini; runbook bagian C memakainya. | Sebelum hari pindah |

## Selesai

| ID | Keputusan | Jawaban | Commit |
| --- | --- | --- | --- |
| P1 | Batas skema aktif (dana, anggota, durasi) untuk 21 skema v1 | **Diturunkan dari dump saat migrasi, tidak diisi tangan.** v1 tidak punya batas dana dan durasi, tetapi punya batas anggota per kategori periode. Anggota = `jumlah_anggota` kategori v1 terbaru (8 untuk All Skema 2026, 10 untuk Mandiri dan Kemitraan, 3 untuk Pascasarjana; v1 tidak menghitung ketua, sama dengan v2); dana = dana terbesar yang pernah diajukan di skema itu (tidak ada pengajuan hasil migrasi yang terkunci batas RAB); durasi 12 bulan. Diturunkan saat jalan supaya dump hari pindah tidak berhenti karena skema baru. Tiga plafon tampak seperti salah ketik v1 (RPI 25.000.002, RPP PUI 20.000.020, RI 25.955.000) dan dua skema hanya punya satu-dua pengajuan besar (Penelitian Kemitraan 174.680.000, Pengmas Kemitraan 363.764.957): admin menyesuaikannya di Konfigurasi Skema sesudah go-live bila pedoman LPPM berbeda. | `be47171e` |
| P2 | NIDN ganda #10/#139, #74/#212, #98/#142 | Ketiga pasangan adalah orang yang sama (nama, NIP, atau SINTA sama). NIDN tetap pada akun yang terakhir dipakai login (#10, #74, #142); duplikatnya (#139, #212, #98) dikosongkan lewat `rules.php`. Akun duplikat tetap dimigrasikan; reviewer #94 milik #98 sudah Tidak Aktif, jadi tidak ada tugas tertinggal. | `be47171e` |
| P3 | Komponen RAB ganda (18 v1 + 7 seeder) | Set v1 dipertahankan; 7 komponen bawaan seeder yang tidak dipakai v1 dinonaktifkan (bukan dihapus) oleh langkah `komponen-rab` dan dilaporkan `retired_reference`. | `be47171e` |
| P6 | Peran pemantau v1 (Kaprodi, Kajur, Penjamin Mutu, Dekan) | Tidak untuk go-live: mereka dimigrasikan sebagai peneliti (desain §6.2 butir 2), tidak menghalangi migrasi. Bila LPPM masih membutuhkan pemantauan per prodi/jurusan sesudah go-live, layar itu digarap sebagai fitur baru lewat DDD dan BDD. | keputusan, tanpa commit |
| P7 | Nama pengirim email "Laravel" | `scripts/staging/migrate-v1.sh` menolak jalan bila `APP_NAME` di `.env` kosong atau `Laravel`, jadi staging dan produksi tidak bisa lolos tanpa `APP_NAME=SIMPAS`; `.env.example` sudah benar. `.env` dev lokal masih `Laravel` (email dev hanya ke log); ganti kapan saja dengan `APP_NAME=SIMPAS`. | `2ae99b69` |
| P8 | Keputusan builder MIG-2 | Dipertahankan semuanya (README bagian MIG-2): pemetaan peran, reviewer `internal`, kode `V1-<id>`, masa tugas turunan, email dikecilkan. Tidak ada yang bertentangan dengan data v1. | keputusan, tanpa commit |
| P9 | Tanggal monev periode aktif (#24, #25, #27, #28, #29, #32) | **Diturunkan dari dump persis seperti gerbang v1**: Batas Pengiriman = `close_time`, semua tenggat lain = `last_progress_time` (data v1: tidak ada evaluasi proposal maupun perbaikan revisi sesudah akhir periode). Operator menggeser lewat Perpanjang Periode sesudah go-live. Periode #27 dan #28 berakhir 1 Jan 2027 00:00, satu menit sesudah pengiriman ditutup, sama dengan v1: perpanjang akhir periode (`last_progress_time`) di v1 sebelum hari pindah (ikut terbawa) atau Batas Evaluasi lewat Perpanjang Periode di v2 sesudahnya. | `be47171e` |
| P10 | Keputusan builder MIG-3 | Dipertahankan semuanya (README bagian MIG-3 butir 1 s.d. 12). | keputusan, tanpa commit |
| P11 | Keputusan builder MIG-4 | Dipertahankan semuanya, termasuk butir 1 (putaran ditulis migrasi untuk review berjalan) karena v2 tidak punya aksi operator membuka putaran. | keputusan, tanpa commit |
| P12 | Keputusan builder MIG-5 | Dipertahankan semuanya. Butir 1: GET/HEAD tidak dipindah (log audit v2 tidak mencatat kunjungan; baris utuhnya tetap di dump). Butir 8: lampiran pengumuman di disk `public`, karena v1 sendiri menampilkannya ke tamu dan layar v2 membutuhkannya. | keputusan, tanpa commit |
| P15 | 5 PKS v1 menempel pada pengajuan Penelitian (semuanya skema Riset Kerjasama Dalam Negeri) | Dipindah apa adanya sebagai riwayat dan diterima pemeriksa (`accepted_exception`). BR-RO-02 tidak diubah: PKS baru tetap hanya untuk pengajuan bergolongan pengabdian. Bila LPPM ingin PKS juga untuk riset kerja sama, BR-RO-02 diubah dulu di DDD, lalu golongan tipe PKS (`output_type_definitions.submission_type`) dikosongkan lewat seeder dan migration data. | `5c142592` |
| P16 | Periode v1 ber-`can_update_luaran` (#6 2024, #7 2025 Batch 1) | v1 tetap menerima luaran dan laporan monev periode ini berbulan-bulan sesudah akhirnya (sampai September 2026). Batas Akhir unggah luaran dan tenggat monev keduanya dibuka sampai 31 Desember tahun sesudah migrasi dijalankan (dilaporkan `derived_value`); operator menutup atau menggesernya lewat Perpanjang Periode. Tanpa ini peneliti 2024 dan 2025 terkunci "Batas unggah luaran sudah lewat" begitu v2 dibuka. | `55a83b7c` |
| B35 | Teks DDD BR-SCH-09 | Kode tetap; BR-SCH-09 ditulis ulang (kolom `scheme_id`/`trl_id` satu-satunya sumber kebenaran, jawaban pemilih boleh tersimpan sebagai catatan masukan), ADR 0021. | `9417bb4d` |
| M1–M6 | Keputusan migrasi v1 (status akun, hasil monev, tanggal monev, pengajuan ganda BR-SM-01, status menggantung, review berjalan) | Pemilik mengikuti semua rekomendasi (2026-11-22); dicatat di desain migrasi §5 butir 4–9 | keputusan, tanpa commit |
| M8 butir 1, 3 | NIDN `-` dan nol semua dianggap kosong; turunkan `max.mixed` | Ya, keduanya | `4f4866d2` |
| K-1 | Jenis langkah yang sudah dipakai pengajuan dikunci | Dikunci (2026-11-11), ADR 0019 | `d35c4ce5` |
