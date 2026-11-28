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

| ID | Apa | Rekomendasi | Cara menjawab | Batas |
| --- | --- | --- | --- | --- |
| P1 | **Batas skema aktif.** v1 tidak punya batas dana, batas anggota, dan durasi skema, padahal v2 mewajibkannya. 21 skema aktif v1 butuh nilai asli. | Isi dari pedoman LPPM tiap skema. `max_members` = jumlah anggota tim aktif; 0 berarti tidak dibatasi. | Isi `max_budget` (rupiah utuh), `max_members`, `duration_months` (bulan) di `database/legacy/schemes.php`. Tanpa itu langkah `skema` berhenti dengan daftar id. | Sebelum latihan resmi |
| P2 | **NIDN ganda** (dulu M8 butir 2). 3 NIDN dipakai 2 profil: pasangan #10/#139, #74/#212, #98/#142. NIDN di v2 unik (BR-IAM-02). | Per pasangan, pilih profil yang benar-benar pemilik NIDN itu. | Untuk profil yang **bukan** pemilik, tulis di `database/legacy/rules.php` bagian `fix`: `'user_profiles' => [<id> => ['nidn' => null]]` (hanya id, tanpa data pribadi). Tanpa itu langkah `profil` berhenti dengan daftar id. | Sebelum latihan resmi |
| P3 | **Komponen RAB ganda** (dulu M9). Migrasi membuat 18 komponen RAB v1 di samping 7 komponen bawaan seeder v2; tidak ada nama yang sama, jadi peneliti melihat sekitar 25 komponen aktif. | Pertahankan set v1 (dipakai pengajuan lama), nonaktifkan set bawaan seeder. | Tulis pilihan di sini; builder menerapkannya (seeder atau langkah tambahan). | Sebelum hari pindah |
| P4 | **Salinan storage v1.** Tanpa salinan, 199 foto profil tercatat `missing_file`; salinan asli juga memunculkan `rejected_file` untuk berkas berekstensi berbahaya. | | `rsync` folder `storage/app/private` dari server v1 (perintah di `docker/legacy-migration/README.md`, bagian File v1). Simpan di luar repo. | Sebelum latihan resmi |
| P5 | **Cek login manual** dengan satu akun nyata dan password lamanya di v2 hasil migrasi. Test otomatis hanya membuktikan hash lama diterima; akun asli belum dicoba. | | `php artisan serve` dengan `DB_DATABASE` hasil migrasi, lalu login. Tulis hasilnya di sini. | Saat latihan resmi |
| P6 | **Peran pemantau** (dulu M7). v1 punya Kaprodi, Ketua Jurusan, Penjamin Mutu, dan Dekan yang melihat pengajuan per organisasi. v2 belum punya padanannya, jadi mereka dimigrasikan sebagai peneliti (desain §6.2 butir 2). Perlukah layar pemantauan per organisasi? | Putuskan setelah go-live, berdasarkan apakah LPPM masih memakai laporan per prodi/jurusan. Tidak menghalangi migrasi. | Tulis ya/tidak di sini. | Setelah go-live |
| P7 | **Nama pengirim email** (dulu B24). `.env` lama mengirim email dengan pengirim "Laravel". | | Ganti `APP_NAME=SIMPAS` di `.env` dev dan staging (`.env.example` sudah benar). | Sebelum hari pindah |
| P8 | **Keputusan builder MIG-2 yang boleh dibalik.** Daftar lengkap ada di rencana MIG-2 bagian "Keputusan builder": Super Admin v1 → `admin`, Admin v1 → `operator`, semua reviewer v1 `internal`, kode skema `V1-<id>`, masa tugas reviewer diturunkan dari tahun + status, email dikecilkan. | Biarkan kecuali ada yang keliru. | Tulis butir yang ingin dibalik di sini. | Sebelum hari pindah |
| P9 | **Tanggal monev periode aktif.** v1 hanya menyimpan Batas Pengiriman (`close_time`); v2 butuh Batas Evaluasi, Batas Revisi, Batas Akhir, serta Batas Laporan dan Batas Evaluasi tiap siklus monev. Enam periode v1 masih aktif (#24, #25, #27, #28, #29, #32). Tanpa tanggalnya langkah `periode` berhenti dengan daftar id dan kunci yang kosong. | Isi dari kalender LPPM; periode #27 dan #28 masih menerima pengajuan sampai 31 Des 2026. | Isi `database/legacy/period_dates.php` ('YYYY-MM-DD HH:MM', jam Makassar). Urutan diperiksa seperti cek kesiapan v2 (BR-FE-36): Batas Evaluasi dan Batas Laporan Monev I tidak lebih awal dari Batas Pengiriman, Batas Revisi tidak lebih awal dari Batas Evaluasi, tiap siklus Batas Evaluasi tidak lebih awal dari Batas Laporannya, Batas Laporan siklus berurutan (tanggal sama boleh). Kunci `monev` hanya untuk periode yang tahap monevnya tertaut (pesan kesalahan menyebut kunci yang kurang). | Sebelum latihan resmi |
| P10 | **Keputusan builder MIG-3 yang boleh dibalik.** Daftar lengkap ada di README `docker/legacy-migration/README.md` bagian MIG-3 (butir 1 s.d. 12): struktur tahap per jenis, field Form pengajuan v1, `trl_id` kosong, Form v1 aktif dan terbit, nama periode ganda diberi akhiran, status menurut tabel desain §6.4, anggota Menunggu/Ditolak menjadi `inactive`, pemetaan mitra dan target luaran, aturan file dokumen. Tambahan: pengajuan v1 berstatus selain "Menunggu Persetujuan" dengan `is_submitted = 0` dilaporkan `unknown_status` dan dilewati (lebih sempit daripada desain §6.4 baris 1; dump saat ini tidak punya kasusnya). | Biarkan kecuali ada yang keliru. | Tulis butir yang ingin dibalik di sini. | Sebelum hari pindah |
| P11 | **Keputusan builder MIG-4 yang boleh dibalik.** Daftar lengkap ada di README `docker/legacy-migration/README.md` bagian MIG-4 (butir 1 s.d. 13). **Butir 1 menyimpang dari desain §5 butir 9:** putaran untuk review v1 yang masih berjalan ditulis migrasi (satu putaran penilaian berjalan untuk Menunggu Persetujuan, putaran pemeriksaan berjalan untuk Telah Direvisi), karena v2 tidak punya aksi operator untuk membuka putaran dan pengajuan tanpa putaran tidak pernah siap diputuskan. Lainnya: satu Form Evaluasi proposal per jenis berversi menurut generasi komponen, satu Form monev per (jenis, monev) dengan field Hasil Monev (v1) yang tidak wajib, kursi ganda orang yang sama digabung (skor kursi yang kalah hanya di arsip), catatan draf dan kosong tidak dipindah, perbaikan menjadi balasan pengusul, konflik kepentingan v1 dipindah apa adanya dan masuk daftar tindak lanjut operator. | Biarkan kecuali ada yang keliru; butir 1 dibalik hanya bila ada aksi operator membuka putaran. | Tulis butir yang ingin dibalik di sini. | Sebelum hari pindah |

## Selesai

| ID | Keputusan | Jawaban | Commit |
| --- | --- | --- | --- |
| M1–M6 | Keputusan migrasi v1 (status akun, hasil monev, tanggal monev, pengajuan ganda BR-SM-01, status menggantung, review berjalan) | Pemilik mengikuti semua rekomendasi (2026-11-22); dicatat di desain migrasi §5 butir 4–9 | keputusan, tanpa commit |
| M8 butir 1, 3 | NIDN `-` dan nol semua dianggap kosong; turunkan `max.mixed` | Ya, keduanya | `4f4866d2` |
| K-1 | Jenis langkah yang sudah dipakai pengajuan dikunci | Dikunci (2026-11-11), ADR 0019 | `d35c4ce5` |
