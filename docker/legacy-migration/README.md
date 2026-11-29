# Lingkungan migrasi data v1

Lingkungan sementara untuk migrasi data SIMPAS v1 ke v2: MariaDB 10.11 berisi dump v1, ditambah image PHP 8.4
dengan driver `pdo_mysql` dan `pdo_pgsql`. Image ini hanya untuk migrasi; image produksi dan staging tidak berubah.
Sumber v1 hanya dibaca. Dump dan storage v1 tidak boleh di-commit.

## Menyalakan database v1

```bash
LEGACY_DUMP=/path/absolut/ke/simpas.sql docker compose \
  -f docker/legacy-migration/compose.yml -f docker/legacy-migration/compose.restore.yml up -d --wait legacy-db
```

Berkas `compose.restore.yml` (yang me-mount dump) hanya dipakai pada nyala pertama, saat volume masih kosong.
Tanpa `LEGACY_DUMP`, perintah itu gagal. Bila `up` dijalankan tanpa berkas itu, database kosong dan healthcheck
gagal (`--wait` melaporkannya). Kata sandi root bawaan `legacy`; ubah dengan `LEGACY_DB_PASSWORD`. Perintah lain
(`start`, `stop`, `exec`, `run`, `down`) tidak butuh variabel apa pun.

Pada nyala pertama, dump dipulihkan otomatis (beberapa menit). Healthcheck menyambung lewat TCP, yang baru terbuka
setelah pemulihan selesai, jadi `up -d --wait` baru kembali saat semua tabel sudah terisi (batas tunggu 15 menit).
Cek dengan:

```bash
docker compose -f docker/legacy-migration/compose.yml exec legacy-db \
  mariadb -uroot -plegacy simpas_v1 -N -e "select count(*) from users"
```

**Pemulihan yang gagal atau terputus** (container mati, memori habis, dump salah) meninggalkan volume yang tidak
kosong tapi isinya sebagian. Entrypoint MariaDB melewati pemulihan bila volume tidak kosong, jadi menyalakan ulang
tidak memperbaikinya. Buang volume lalu ulangi perintah nyala pertama:

```bash
docker compose -f docker/legacy-migration/compose.yml down -v
```

Laporan `legacy:profile` memuat jumlah baris per tabel sumber; bandingkan dengan dump bila ragu.

Container hanya terikat ke `127.0.0.1:33061`, tidak terbuka ke jaringan luar. Nilai ini sejalan dengan koneksi
`legacy` di aplikasi (`LEGACY_DB_HOST`, `LEGACY_DB_PORT=33061`, `LEGACY_DB_DATABASE=simpas_v1`,
`LEGACY_DB_USERNAME=root`, `LEGACY_DB_PASSWORD`). Bawaan aplikasi untuk kata sandi juga `legacy`, jadi koneksi
`legacy` tidak butuh variabel apa pun selama kata sandi compose tidak diubah.

## Menjalankan perintah lewat runner

Jalankan sebagai pengguna host supaya berkas yang ditulis ke repo tidak dimiliki root:

```bash
docker compose -f docker/legacy-migration/compose.yml run --rm \
  --user "$(id -u):$(id -g)" runner php artisan list
```

Runner memakai `network_mode: host` dan me-mount repo ke `/app`, jadi aplikasi membaca `.env` repo dan
`127.0.0.1` adalah host. Image menyetel `memory_limit=512M` untuk PHP CLI; tidak perlu `-d memory_limit`.
Variabel dari `-e` menimpa nilai `.env`.

### Profil data v1

Hanya membaca koneksi `legacy`; database v2 tidak disentuh.

```bash
docker compose -f docker/legacy-migration/compose.yml run --rm \
  --user "$(id -u):$(id -g)" runner php artisan legacy:profile
```

Laporan ditulis ke `storage/app/private/legacy-migration/profile-<waktu>.md` dan `.json` (tidak ikut git). Opsi
`--report=/app/storage/app/private/legacy-migration/nama` memakai path dasar sendiri (ditambah `.md` dan `.json`).
Bila kata sandi compose diubah, tambahkan `-e LEGACY_DB_PASSWORD=...` sebelum `runner`.

### Migrasi ke v2

Target diambil dari `DB_*` di `.env` (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). Bila
target berbeda dari `.env`, timpa dengan `-e`. Target harus sudah dimigrasi (`php artisan migrate`) dan kosong:
`legacy:migrate` menolak jalan bila `legacy_id_maps`, `legacy_files`, atau `form_submissions` berisi baris. Contoh dengan port
dan database target yang berbeda dari `.env`:

```bash
docker compose -f docker/legacy-migration/compose.yml run --rm \
  --user "$(id -u):$(id -g)" -e DB_PORT=5432 -e DB_DATABASE=simpas_migrasi \
  runner php artisan legacy:migrate
```

Opsi:

- `--until=<langkah>` berhenti sesudah langkah itu (langkah sebelumnya tetap jalan). Tidak ada `--only`: target
  harus kosong, jadi satu langkah tidak bisa dijalankan sendiri di atas hasil jalan sebelumnya (ADR 0020).
- `--report=<path dasar>` seperti pada profil; bawaannya `storage/app/private/legacy-migration/migrate-<waktu>`.

Laporan selalu ditulis, juga saat gagal; kegagalan sebelum langkah pertama (berkas aturan, `--until` salah,
target tidak kosong atau belum dimigrasi) tercatat sebagai `persiapan`. Kode keluar 1 berarti gagal.

### Urutan siap target

Target harus kosong dan siap sebelum `legacy:migrate`. Pakai `ReferenceDataSeeder`, **bukan** `db:seed` biasa
(`DatabaseSeeder` memuat akun dummy):

```bash
R="docker compose -f docker/legacy-migration/compose.yml run --rm --user $(id -u):$(id -g) \
  -e DB_PORT=5432 -e DB_DATABASE=simpas_migrasi -e APP_URL=http://localhost \
  -v /path/lokal/storage-v1:/legacy-storage:ro -e LEGACY_STORAGE_PATH=/legacy-storage runner"
$R php artisan migrate --force
$R php artisan db:seed --class=ReferenceDataSeeder --force
$R php artisan legacy:migrate
```

**Sebelum setiap jalan ulang**, kosongkan juga `storage/app/private/legacy/` dan `storage/app/public/announcements/legacy/`
bersamaan dengan membuat ulang database (`rm -rf storage/app/private/legacy/ storage/app/public/announcements/legacy/`). File
disalin di luar transaksi database, dan `migrate:fresh` tidak menghapusnya; sisa salinan lama berisi data pribadi dan tidak
boleh tertinggal.

**Hari pindah.** Runner menulis file ke `storage/app/private/legacy/` dan lampiran pengumuman ke
`storage/app/public/announcements/legacy/` milik repo yang di-mount. Agar file itu dilayani aplikasi produksi, jalankan
runner dari checkout produksi (storage-nya dipakai langsung), atau pindahkan kedua folder `legacy/` itu ke storage aplikasi
produksi bersama manifest `legacy_files` yang sudah ada di database.

Langkah berjalan menurut urutan FK: `organisasi`, `komponen-rab`, `skema`, `pengguna`, `profil`, `reviewer` (MIG-2),
lalu `form-v1`, `periode`, `pengajuan`, `anggota`, `mahasiswa`, `mitra`, `rab`, `target-luaran` (MIG-3), lalu
`evaluasi-proposal-v1`, `evaluasi-monev-v1`, `review`, `revisi`, `putaran`, `laporan-monev`, `penilaian-monev` (MIG-4),
lalu `luaran`, `pengumuman`, `aktivitas` (MIG-5), dan terakhir `tindak-lanjut` (MIG-4), yang hanya membaca v2.
Langkah menulis lewat `DB::table()` tanpa Action, event, atau notifikasi (ADR 0020), jadi tidak ada email terkirim.
Password lama tetap berlaku karena hash bcrypt v1 disalin apa adanya; pengguna masuk lewat form login v2.

**Berkas isian pemilik.** `database/legacy/schemes.php` boleh kosong (bawaan repo): batas setiap skema diturunkan dari
dump saat migrasi (`DerivedSchemeLimits`, keputusan pemilik P1). Anggota = `jumlah_anggota` kategori v1 terbaru yang memuat
skema (di v1 tidak menghitung ketua, sama dengan `research_members` v2), selain itu anggota terbanyak pengajuannya; dana =
dana terbesar yang pernah diajukan di skema itu (skema aktif tanpa pengajuan: plafon terbesar jenis pengajuannya); durasi
12 bulan. Entri di berkas menimpa turunan untuk satu skema; hanya skema aktif tanpa pengajuan maupun kategori yang
menghentikan langkah `skema`. Diturunkan saat jalan, bukan disalin ke berkas, supaya dump hari pindah (skema atau pengajuan
baru) tidak membuat langkah berhenti. Sesudah go-live batas diubah lewat Konfigurasi Skema.
`database/legacy/rules.php` memuat keputusan per baris (`skip`/`fix`); kini berisi tiga perbaikan NIDN ganda (P2: NIDN
tetap pada akun yang terakhir dipakai login, duplikatnya dikosongkan). Kedua berkas hanya berisi id, tanpa data pribadi.
Semua isian dan keputusan pemilik terkumpul di [`docs/plans/keputusan-pemilik.md`](../../docs/plans/keputusan-pemilik.md).

**Keputusan builder (pemilik boleh membalik):**

1. Peran: Super Admin ke `admin`; Admin ke `operator` (ditambah `researcher` bila profilnya pernah jadi pengusul atau
   anggota); peran v1 lain ke `researcher`. Nama peran dibaca dari tabel `roles` v1.
2. Pendaftar belum verifikasi (status v1 NULL): aktif, `email_verified_at` kosong, `researcher`, profil `pending`;
   mereka menyelesaikan verifikasi email di v2 (`unverified_registration`).
3. Akun Aktif ke `is_active = true`, Diblokir ke `false`; `email_verified_at` kosong diisi waktu mulai langkah.
4. Nama user dari `user_profiles.nama`; tanpa profil dipakai bagian lokal email (`derived_value`) dan profil minimal dibuat
   (`user_without_profile`).
5. Reviewer semuanya `internal`; satu reviewer per orang, masa tugas dari tahun terkecil sampai tahun Aktif terbesar
   (turunan dilaporkan `derived_value`); semua id baris v1 orang itu dipetakan ke satu reviewer v2.
6. Skema berkode `V1-<id>`; skema tanpa baris di `schemes.php` memakai batas turunan di atas (`derived_value`). Jenis
   pengajuan mendapat golongan `kind` dari awal namanya (Penelitian/Riset = `research`; Pengabdian/Pengmas/Abdimas =
   `community_service`; nama lain seperti BIMA kosong dan dilaporkan), dibaca BR-RO-02 (B32).
7. TKT yang diizinkan skema = gabungan rentang v1 ("4-6" menjadi 4, 5, 6; "-" berarti tidak ada).
8. Email dikecilkan (login v2 membedakan huruf besar kecil; temuan `derived_value` "email dikecilkan"); dua pengguna yang
   bertabrakan setelah dikecilkan menghentikan langkah `pengguna` dengan daftar id. Arsip `users` membuang `password`, `remember_token`, `last_session_id`, `session_expires_at`.
9. Fokus riset dan jenis luaran dimigrasikan di MIG-3 bersama pengajuan.

**Membaca kode temuan.** Tiap bagian laporan `migrate-*.md` memakai nama kodenya; yang baru di MIG-2:
`user_without_profile` (profil minimal dibuat), `unverified_registration` (belum verifikasi email, perilaku
normal), `created_reference` (prodi tanpa padanan dibuat di bawah jurusannya), `derived_value` (nilai diturunkan,
bukan dari v1 langsung), `missing_file` dan `rejected_file` (foto profil tidak ada di salinan storage atau ditolak
aturan ekstensi dan ukuran). Tabel "Hitungan sumber dan target" membandingkan baris v1 dan baris v2 per langkah;
selisih yang wajar dijelaskan temuan (mis. `reviewers` 318 baris v1 menjadi 190 orang).

**Latihan 2026-11-28 pada dump asli** (target `simpas_migrasi` di PostgreSQL kosong, storage v1 berupa direktori
kosong): kode keluar 0, durasi 3 detik. Hitungan sumber ke target: `faculties` 7 ke 7, `study_programs` 26 ke 26,
`budget_plan_components` 18 ke 18, `schemes` 57 ke 57, `scheme_level_of_technology_readinesses` 69 ke
`scheme_allowed_trls` 177, `users` 592 ke 592, `user_profiles` 446 ke 446 (146 profil minimal tambahan), `reviewers`
318 baris ke 190 reviewer. Temuan: `user_without_profile` 146, `missing_file` 199 (semua foto, karena storage kosong),
`created_reference` 1, `derived_value` 296 (36 skema nonaktif, 146 nama dari email, 114 reviewer),
`unverified_registration` 32. **Batas skema aktif dan pilihan NIDN pada latihan itu hanya nilai sementara** (semua
skema aktif dana 1, anggota tak dibatasi, durasi 12; NIDN id yang lebih besar dari tiap pasangan dikosongkan); nilai
itu tidak di-commit. `rejected_file` belum teramati karena storage v1 belum disalin. Cek login dengan akun nyata
belum dilakukan.

## MIG-3: Form v1, periode, pengajuan

Delapan langkah sesudah MIG-2, semuanya lewat `DB::table()` (ADR 0020):

| Langkah | Isi |
| --- | --- |
| `form-v1` | Satu Form pengajuan per jenis pengajuan v1, satu tahap per jenis, versi 1, aktif dan terbit. Struktur diturunkan dari data (`monevs`, `file_types`). |
| `periode` | Periode v1 dengan nama, Batas Pengiriman, tanggal lain, dan pakuan tahap ke versi 1. |
| `pengajuan` | `form_submissions` dalam keadaan akhir (dengan `legacy_id`), isian, dan berkas proposal. |
| `anggota`, `mahasiswa`, `mitra` | `research_members`, `student_members`, mitra pengajuan. |
| `rab`, `target-luaran` | `budget_line_items` dan target luaran. |

**Berkas tanggal.** `database/legacy/period_dates.php` boleh kosong (bawaan repo). Tanpa entri, kalender setiap periode
diturunkan dari v1 (`PeriodCalendar::fromV1`, keputusan pemilik P9): Batas Pengiriman = `close_time`, tenggat lain =
`last_progress_time`, persis seperti gerbang v1; periode aktif dilaporkan `derived_value`. Periode ber-`can_update_luaran`
(v1 #6 dan #7) tetap menerima laporan monev dan unggah luaran sesudah akhirnya seperti di v1, jadi kedua langkah itu dibuka
sampai 31 Desember tahun sesudah migrasi dijalankan (dilaporkan `derived_value`; v1 tidak pernah menerima evaluasi proposal
maupun perbaikan revisi sesudah akhir periode, jadi keduanya tetap di akhir periode). Entri di berkas menimpa kalender
turunan untuk satu periode aktif dan harus lengkap: kunci yang kosong menghentikan langkah `periode`. Sesudah go-live
tenggat digeser lewat Perpanjang Periode.
Tanggal yang salah urut menurut cek kesiapan v2 (BR-FE-36) juga menghentikan jalan dengan pesan
`submission_periods#<id>.<kunci>: tidak boleh lebih awal dari ...`, misalnya Batas Evaluasi sebelum Batas Pengiriman.

**Keputusan builder MIG-3 (pemilik boleh membalik, tugas P10):**

1. Tahap per jenis: Pengajuan (dinilai), Laporan Monev 1..n (dinilai), Unggah Luaran (tidak dinilai). Siklus = urutan persen
   monev yang dipakai jenis itu: Penelitian, Pengabdian, Penelitian Kemitraan punya Monev I (70%) dan II (100%); Penelitian
   Berbasis Luaran hanya 100% (Monev I); BIMA dan Pengmas Kemitraan 2026 tanpa monev.
2. File tambahan tanpa persen masuk Form monev terakhir jenis itu; bila jenis itu tidak punya monev dibuat satu Laporan Monev I.
3. Field Form pengajuan v1 sama untuk semua jenis; hanya Judul dan Skema wajib. Skema ditulis di kolom `scheme_id` dan,
   seperti wizard v2, juga sebagai isian (id skema v2), sehingga pengajuan Perlu Revisi bisa dikirim ulang (BR-SM-02;
   diperbaiki di MIG-5). `jumlah_anggota`, `jumlah_lab`, `jumlah_mahasiswa`, `batas_pengecualian` hanya diarsip.
4. `trl_id` kosong; kategori TKT v1 menjadi isian teks "Kategori TKT (v1)".
5. Form, tahap, dan langkah v1 aktif dan terbit, berstempel waktu pengajuan v1 tertua (BR-FE-11).
6. Periode: nama di-trim, nama ganda diberi akhiran `(v1 #<id>)`; aktif bila `last_progress_time` (jam Makassar) masih di
   depan; periode tidak aktif punya semua tanggal tertutup. `can_update_luaran`, `can_update_member`, kuota kategori hanya diarsip.
7. Setiap pasangan (periode, tahap tertaut) dipaku ke versi 1.
8. Status menurut tabel desain §6.4; Disetujui dengan `is_submitted = 0` ditulis terkirim (`derived_value`); status lain dengan
   `is_submitted = 0` selain "Menunggu Persetujuan" dilaporkan `unknown_status` dan dilewati.
9. Anggota: pengusul tidak menjadi anggota; Disetujui dan Anggota `active`, Menunggu dan Ditolak `inactive`; pasangan ganda digabung.
10. Mitra: jabatan, alamat, telepon masuk `description`; mitra tanpa nama dilewati (`invalid_value`).
11. Target luaran dipetakan ke kode `output_type_definitions`; nama lain `invalid_value` dan dilewati.
12. File dokumen: ekstensi yang bisa dieksekusi server atau browser ditolak (`rejected_file`); tanpa batas ukuran.

BR-SM-01: index unik pengajuan aktif mengecualikan baris ber-`legacy_id`, tetapi penjaga PHP tetap menghitungnya, jadi peneliti
yang punya pengajuan v1 aktif tetap tidak bisa mengirim pengajuan v2 kedua ke skema yang sama.

**Tanggal kirim.** Tanggal dan tahun pengajuan v2 dibaca dari entri audit submit pertama (W7, W149), jadi setiap pengajuan v1
yang terkirim mendapat satu entri `Pengajuan disubmit` (log `audit`, `properties` hanya id v1) bertanggal `created_at` v1;
draf tidak. `created_at` v1 yang kosong diturunkan dari `updated_at`, lalu `open_time` periode, lalu jangkar Form v1
(`derived_value` "created_at kosong, diturunkan dari ..."). Tabel hitungan memuat baris `submissions` ke `activity_log`.

**Teks panjang.** Kolom teks v2 lebih pendek daripada v1 (panjangnya dibaca dari skema target, kini 191 karakter): item dan
satuan RAB, nama dan prodi mahasiswa, nama dan kontak mitra, serta nama periode (sebelum akhiran) dipotong per karakter dan
dilaporkan `invalid_value` "<kolom> dipotong ke 191 karakter"; baris utuhnya tetap di `legacy_records`. NIM tidak dipotong:
baris dengan NIM terlalu panjang dilewati (`invalid_value` "nim melebihi panjang kolom").

**Proposal.** File proposal disalin di dalam transaksi langkah `pengajuan`. Penyalinan dan durasinya belum dilatih pada storage
v1 asli: latihan memakai storage kosong, jadi semua proposal menjadi `missing_file` (tugas P4).

**Latihan MIG-3 2026-11-28 pada dump asli** (target `simpas_migrasi` kosong, storage v1 berupa direktori kosong; diulang
sesudah perbaikan review akhir): kode keluar 0, durasi 9 detik. Hitungan sumber ke target: `submission_types` 6 ke 6 tahap
(19 langkah: 6 Pengajuan, 7 Laporan Monev, 6 Unggah Luaran), `submission_periods` 29 ke 29, `submissions` 2.173 ke 2.173
(Disetujui 1.907, Ditolak 163, Perlu Revisi 57, Dikirim Ulang 9, draf 25, Dikirim 10, Sedang Dinilai 2), 2.148 pengajuan
terkirim ke 2.148 entri audit `Pengajuan disubmit` di `activity_log` (tahun kirim 2018 sampai 2026), `submission_members`
5.585 ke 3.554 anggota (2.022 ketua menjadi `submitted_by`, 9 pasangan ganda digabung), `submission_student_members` 7.011
ke 6.953 (58 baris pada 46 NIM ganda dilewati), `submission_partners` 2.793 ke 2.777 (16 tanpa nama),
`submission_budget_plans` 27.403 ke 27.403, `submission_outers` 1.179 ke 1.179. Temuan MIG-3: `missing_file` 1.813 (semua
proposal, karena storage kosong), `derived_value` 12 (6 Disetujui tanpa `is_submitted`, 4 nama periode ganda, 2 pengajuan
tanpa `created_at` yang diturunkan dari `open_time` periode), `duplicate_row` 67, `invalid_value` 24 (16 mitra tanpa nama,
7 item RAB "item_name dipotong ke 191 karakter", 1 RAB dengan total berbeda dari volume kali harga). Tidak ada nama
mahasiswa, prodi, mitra, atau periode yang dipotong, dan tidak ada NIM yang terlalu panjang. Latihan pertama menemukan satu
bug: item RAB 238 karakter melebihi kolom v2 (191) dan menggagalkan langkah `rab`; kini semua kolom teks bebas MIG-3
dipotong dan dilaporkan, baris utuhnya tetap di `legacy_records`. Tanggal periode, batas skema, dan pilihan NIDN pada
latihan itu hanya nilai sementara yang tidak di-commit.

## MIG-4: review dan monev

Delapan langkah sesudah MIG-3, semuanya lewat `DB::table()` (ADR 0020). Rencana:
[`2026-11-28-mig4-review-monev.md`](../../docs/plans/2026-11-28-mig4-review-monev.md).

| Langkah | Isi |
| --- | --- |
| `evaluasi-proposal-v1` | Rubrik v1 (komponen, indikator, skala) menjadi satu Form Evaluasi berversi yang terbit per jenis, ditautkan wajib ke langkah Pengajuan Form v1. |
| `evaluasi-monev-v1` | Kuesioner v1 menjadi Form Evaluasi per (jenis, monev), satu versi per kuesioner, ditautkan ke langkah siklusnya. |
| `review` | Kursi reviewer (`submission_reviewers`), lembar terkirim per versi yang dinilai, jawaban, dan pakuan versi per kohort. |
| `revisi` | Catatan revisi reviewer menjadi `review_summaries` berlampiran; perbaikan pengusul menjadi balasan di ulirnya beserta entri audit kirim ulang. |
| `putaran` | Putaran review dari keadaan v2 yang sudah ditulis (tidak membaca v1). |
| `laporan-monev` | Laporan monev anak per (pengajuan, siklus) dengan file tambahan v1 sebagai isian dan entri audit kirim. |
| `penilaian-monev` | Kursi reviewer monev, lembar kuesioner, dan Hasil Monev v1. |
| `tindak-lanjut` | Temuan `operator_follow_up`: pengajuan v1 yang masih menunggu keputusan dan kursi reviewer yang juga pengusul atau anggota (BR-REV-02). Hanya membaca v2. |

**Keputusan builder MIG-4 (pemilik boleh membalik, tugas P11):**

1. **Putaran untuk review berjalan ditulis**, mengikuti backfill rilis P1. Ini menyimpang dari desain §5 butir 9 (operator
   membuka putaran manual): v2 tidak punya aksi operator untuk itu, dan pengajuan tanpa putaran tidak pernah siap diputuskan.
   Menunggu Persetujuan mendapat satu putaran penilaian berjalan; bila semua reviewernya sudah mengirim lembar, putaran itu
   langsung disimpulkan siap diputuskan, karena di v2 hanya peserta terakhir yang menekan Selesai yang menyimpulkannya. Telah
   Direvisi mendapat putaran pemeriksaan berjalan untuk pemegang catatan terbuka (tanpa catatan terbuka putaran itu langsung
   siap). Pengajuannya tetap masuk daftar tindak lanjut.
2. Form Evaluasi proposal: satu per jenis yang punya komponen, `"Evaluasi Proposal {jenis} (v1)"`; versi 1 = komponen Tidak
   Aktif, versi berikutnya = komponen Aktif. Satu field radio per indikator, deskripsi `"{komponen}: {indikator}"`. Wajib bila
   komponen dan indikatornya Aktif dan versinya satu skema; komponen per skema (BIMA) berakhiran nama skema dan tidak wajib.
3. Opsi skala `"{nama_skala} ({nilai_skala}): {definisi}"`; nilai = `nilai_skala` bila semua nilai di indikator berbeda, selain
   itu kosong. Skala Tidak Aktif atau terhapus menjadi opsi terhapus lunak. Label yang kembar sesudah dipotong berakhiran `(v1 #id)`.
4. Form Evaluasi monev per (jenis, monev v1), `"Evaluasi {monev} {jenis} (v1)"`, versi = kuesioner urut (`version`, id). Aktif
   mengikuti `monevs.is_active`; di tiap langkah hanya Form monev aktif ber-id terbesar yang wajib.
5. Setiap versi Form monev diakhiri field radio `"Hasil Monev (v1)"` (Lolos, Tidak Lolos), tidak wajib.
6. Satu kursi aktif per (pengajuan, reviewer v2); dari baris ganda menang yang skornya paling baru, lalu id terkecil (skor kursi
   yang kalah hanya di arsip). `completed` bila ada lembar, `not_required` tanpa lembar di pengajuan yang sudah diputus, selain
   itu `pending`. Penugasan Form hanya untuk kursi berlembar.
7. Satu lembar terkirim per versi yang dijawab; lembar versi lama mendapat `superseded_at` (BR-REV-19). Kohort dipaku ke versi
   bernomor terbesar yang punya lembar, sejak lembar pertama (BR-REV-18).
8. Hanya catatan terkirim yang dipindah; `open` bila pengajuan Perlu Revisi atau Dikirim Ulang, selain itu `resolved`; catatan
   tanpa teks memakai `"Catatan revisi dari SIMPAS v1 tanpa teks."`.
9. Perbaikan: balasan pengusul `"Perbaikan proposal diunggah di SIMPAS v1."` dengan file perbaikan sebagai lampiran, ditambah
   entri audit `Pengajuan dikirim ulang setelah revisi`. Perbaikan yang menunjuk catatan kosong dipasang ke catatan terbaru.
10. Pengajuan diputus atau Perlu Revisi: putaran 1 penilaian selesai (`needs_revision` bila ada catatan); pengajuan diputus
    bercatatan mendapat putaran 2 pemeriksaan selesai `ready`. Semua peserta Selesai.
11. Laporan monev anak per (pengajuan, siklus) yang punya baris monev atau file; terkirim bila punya isian, bertanggal file
    terakhir yang dipakai. File ganda per field: terbaru menang. Monev pada pengajuan yang belum disetujui tidak dipindah.
12. Form monev tanpa field boleh dikirim apa adanya.
13. Konflik kepentingan v1 dipindah apa adanya dan masuk daftar tindak lanjut; keputusan v1 tidak dibuka ulang.

**Jawaban monev.** Checkbox v1 (dipisah `;`, kadang di beberapa baris) disimpan sebagai larik JSON label opsi, sehingga pilihan
yang memuat koma tetap satu pilihan. Radio disimpan sebagai label opsi yang teksnya sama; yang tidak cocok disimpan apa adanya
(`invalid_value`). Jawaban di kuesioner jenis atau monev lain dan pilihan pada pertanyaan Text dilaporkan `invalid_value`.

**Latihan MIG-4 2026-11-29 pada dump asli** (target `simpas_migrasi` kosong, storage v1 berupa direktori kosong; batas skema,
tanggal periode, dan tiga aturan NIDN hanya nilai sementara yang tidak di-commit): kode keluar 0, durasi seluruh migrasi 52 detik.
Hitungan MIG-4: indikator 165 ke 165 field dan skala 446 ke 446 opsi; kuesioner 39 ke 39 versi, pertanyaan 1.178 ke 1.178
field, pilihan 7.893 ke 7.782 opsi (111 pilihan pada pertanyaan Text dilaporkan); kursi `reviewer_submission_revisions` 4.833 ke
4.792 (41 baris ganda digabung), skor 57.757 ke 57.589 jawaban (168 indikator dinilai ulang); catatan 4.814 ke 3.600 (1.145
baris kosong, 69 draf), perbaikan 722 ke 717 balasan (5 tanpa catatan atau pengusul yang dipindah); 1.961 pengajuan berkursi ke
3.823 putaran (2 draf berkursi dilaporkan); 1.738 pengajuan bersiklus ke 3.127 laporan monev, file 13.261 ke 10 isian (semua
file lain `missing_file` karena storage kosong, tugas P4); baris monev 2.904 ke 2.902 kursi (2 pada pengajuan yang belum
disetujui), jawaban 48.112 ke 45.067 jawaban lembar (termasuk Hasil Monev; 110 jawaban bertumpuk, 34 dilaporkan). Tindak lanjut
operator 96: 78 pengajuan menunggu keputusan, 12 kursi proposal dan 6 kursi monev yang reviewernya anggota. Catatan terkirim
(berstatus "Revisi ke-N" dan dikirim) berjumlah 3.600; fakta rencana menyebut 2.958.

## MIG-5: luaran, pengumuman, aktivitas, pemeriksaan

Tiga langkah sesudah `penilaian-monev`, semuanya lewat `DB::table()` (ADR 0020), ditambah perintah `legacy:verify`. Rencana:
[`2026-11-29-mig5-luaran-pengumuman-audit-pemeriksaan.md`](../../docs/plans/2026-11-29-mig5-luaran-pengumuman-audit-pemeriksaan.md).

| Langkah | Isi |
| --- | --- |
| `luaran` | Luaran terealisasi v1 (`publication_histories`, `articles`, `meeting_histories`, `books`, `pks`, `intellectual_properties`, `prototypes`) menjadi `research_outputs` beserta file buktinya (`research_output_files`). |
| `pengumuman` | `posts` v1 menjadi pengumuman publik, `post_files` Aktif menjadi lampirannya di disk `public`. |
| `aktivitas` | Permintaan v1 yang mengubah data (`user_activity_logs` POST, PUT, PATCH, DELETE) menjadi entri log audit v2. |

**Keputusan builder MIG-5 (pemilik boleh membalik, tugas P12):**

1. **Log aktivitas: hanya POST, PUT, PATCH, DELETE yang dipindah** (34.111 baris). Ini menyimpang dari desain §6.2 butir 10
   (semua baris). GET dan HEAD (156.284) adalah kunjungan halaman, jenis kejadian yang tidak pernah dicatat log audit v2;
   memindahkannya membanjiri Log Audit dan Aktivitas Terbaru operator. Keduanya dilaporkan sebagai satu temuan ringkasan
   `not_migrated`. Pembalikannya cukup mengubah satu konstanta (`MigrateActivityLogs::METHODS`).
2. Entri log v1: `log_name = 'audit'`, deskripsi `"Aktivitas SIMPAS v1 ({METHOD})"`, tanpa subjek, `causer` = pengguna v2,
   `properties = {legacy_id, method, path}`. `path` adalah URL tanpa skema, host, dan query string. IP, user agent, status
   respons, `request_payload`, dan `response_body` tidak dibaca (desain §6.6). Tabel ini tidak diarsip ke `legacy_records`,
   karena isinya sudah tersimpan di `activity_log`.
3. Luaran per tabel (kunci metadata v2 dari kolom v1; kolom lain hanya diarsip):
   - `publication_histories` ke `article`: `title` dari `judul`, `journal_name` dari `nama_jurnal`, `journal_type` dari
     `journal_type_id` (Jurnal Internasional ke `international`, Jurnal Nasional ke `national`), `year` dari `tahun`, `url`
     dari `url`, `doi` kosong; file `file_path_bukti`.
   - `articles` ke `article`: `title` dari `judul`, `url` dari `url`, `year` dari tahun `tanggal`; `journal_name` dan
     `journal_type` kosong.
   - `meeting_histories` ke `meeting`: `title` dari `judul`, `year` dari `tahun`, `description` dari `abstrak`,
     `meeting_type` kosong; file `file_path_bukti`.
   - `books` ke `book`: `title` dari `judul_buku`, `year` dari tahun `tanggal`, `publisher` dan `isbn` kosong; file `file_path`.
   - `pks` ke `pks`: `title` dari `judul_pks`, `involved_parties` dari `pihak_terlibat`, `start_date` dari `tanggal_mulai`,
     `end_date` dari `tanggal_selesai`, `description` dari `deskripsi`; file `file_path`.
   - `intellectual_properties` ke `ip`: `title` dari `judul_penelitian`, `ip_type` (Hak Cipta ke `copyright`, Paten
     Sederhana ke `simple_patent`, Paten (Biasa) ke `patent`, Desain Industri ke `industrial_design`, Merk ke `trademark`),
     `registration_date` dari `tanggal`, `registration_number` dan `status` kosong; file dari `intellectual_property_files`.
   - `prototypes` ke `prototype`: `name` dari `judul_penelitian`, `prototype_type = other`, `description` dari `deskripsi`;
     file dari `prototype_files`.
4. Nilai tidak ditebak. Tahun = tahun 4 digit pertama (1900 s.d. 2099) di teks; teks tanpa tahun menjadi kosong +
   `invalid_value`. Tahun yang diambil dari teks lebih panjang dilaporkan `derived_value`. URL bukan `http(s)://` dan tanggal
   yang tidak berbentuk `Y-m-d` menjadi kosong + `invalid_value`. Isian wajib yang kolom sumbernya kosong di v1 tetap kosong
   dan dilaporkan `invalid_value` "{kolom}: kosong di v1"; kolom kosong untuk isian tidak wajib tidak dilaporkan. Isian wajib
   yang tidak punya kolom sumber dibiarkan kosong.
5. Luaran: `created_by` = pengusul pengajuan v2 (`submitted_by`). `created_at` HKI dan prototipe yang kosong = `created_at`
   file anak tertuanya, selain itu `updated_at` pengajuan v2 (`derived_value`).
6. File luaran: `original_name = "Bukti {label} {n}.{ext}"` (label Artikel, Seminar, Buku, PKS, HKI, Prototipe; n mulai 1
   per luaran), `size` dari salinan. File yang tidak tersalin tidak membuat baris `research_output_files`.
7. Pengumuman: `type = public`, `created_by` = pengguna v2 penulis post, `title` lewat `ColumnText::fit()` (judul kosong
   tetap kosong dan dilaporkan `invalid_value` "judul: kosong di v1"; post-nya tetap dipindah), `content` =
   `AnnouncementHtml::sanitize(isi)`, tanpa target peran. Post yang di v1 tidak tampil (status Tidak Aktif atau tanpa file
   Aktif) mendapat `expired_at` = `updated_at` (`derived_value`), sehingga tersembunyi dari pembaca tetapi tetap ada di layar
   kelola.
8. Lampiran pengumuman: hanya `post_files` Aktif (yang lain `inactive_row`). Disalin ke disk `public` di bawah
   `announcements/legacy/`, `file_name = "Lampiran {n}.{ext}"`, `mime_type` dari disk, `file_size` dari salinan.
   `legacy_files.target_disk` mencatat disknya.
9. Pemeriksa invarian: pelanggaran membuat `legacy:verify` keluar 1. Pengecualian yang diterima tetap dilaporkan per id
   (`accepted_exception`): ADR 0020 butir 3 (diputus tanpa reviewer), BR-SM-01 v1 (desain §5 butir 7), isian file wajib yang
   filenya tidak tersalin, isian wajib luaran tanpa sumber v1, BR-RO-04 tanpa file v1, PKS pada Penelitian (P15), pengusul
   nonaktif pada pengajuan yang sudah diputus. Isian wajib luaran yang kosong diterima hanya bila kuncinya tidak punya kolom
   sumber menurut mapper tabelnya (`OutputMapper::unsourcedKeys()`, "isian wajib tanpa sumber v1"), atau bila langkah `luaran`
   melaporkan `invalid_value` untuk baris v1 itu ("nilai v1 kosong atau tidak sah, dikosongkan", keputusan builder 4); kunci terpetakan yang
   kosong tanpa temuan itu adalah pelanggaran.
10. Contoh uji pemilik (desain §6.7): satu pengajuan induk per (jenis v1, status v2) ber-`legacy_id` terkecil, ditambah satu
    pengajuan yang punya luaran, Monev II, dan catatan revisi. Paling banyak 25, hanya id (`owner_sample`).

**Pemeriksaan sesudah migrasi.** `legacy:verify` hanya membaca v1 dan v2; yang ditulis hanya laporannya:

```bash
$R php artisan legacy:verify
```

Bawaannya membaca laporan `migrate-*.json` terbaru di `storage/app/private/legacy-migration/`; `--migrate-report=<path>`
memakai laporan tertentu, `--report=<path dasar>` seperti pada `legacy:migrate` (bawaan `verify-<waktu>.md` dan `.json`).
Urutan pemeriksaan: rekonsiliasi (`rekonsiliasi-baris`, `rekonsiliasi-dana`, `rekonsiliasi-status`, `rekonsiliasi-file`,
`rekonsiliasi-tabel`), invarian (`invarian-pengajuan`, `invarian-review`, `invarian-akses`, `invarian-luaran`,
`invarian-akun`, `invarian-pengumuman`), lalu `contoh-uji-pemilik`. Pemeriksaan yang melempar dicatat sebagai kegagalan dan
pemeriksaan berikutnya tetap jalan. **Kode keluar 1** bila ada kegagalan (termasuk laporan migrasi yang hilang, rusak, atau
mencatat kegagalan), `invariant_violation`, atau `unexplained_difference`; `accepted_exception` dan `owner_sample` tidak
menghalangi. Tabel v1 yang kosong dicatat "tidak diperiksa".

**Batasan yang diketahui:**

- `FILTER_VALIDATE_URL` menolak sebagian URL yang dipakai orang: pada latihan, 4 URL artikel `http(s)://` yang memuat spasi
  dikosongkan (`invalid_value`); baris utuhnya tetap di `legacy_records`.
- Rekonsiliasi hitungan baris menghitung baris bertemuan lewati sebagai dilewati hanya bila baris itu tidak tertulis ke v2
  (tidak ada di `legacy_id_maps`, dan untuk pengajuan juga tidak ada `form_submissions.legacy_id`). Pasangan yang langkahnya
  tidak mencatat peta id memakai temuan apa adanya, dan `invalid_value` hanya dihitung di `target-luaran`, tempat kode itu
  juga dipakai untuk baris yang dilewati. `rab` kini mencatat peta id setiap baris tertulis (B37), jadi baris RAB tertulis
  bertemuan tidak bisa menutupi baris yang hilang.
  `post_files` hanya dijelaskan oleh `orphan_reference`, `skipped_by_rule`, `inactive_row`, `missing_file`, dan
  `rejected_file`.

**Latihan MIG-5 2026-11-29 pada dump asli** (target `simpas_migrasi` kosong, storage v1 berupa direktori kosong; batas
skema, tanggal periode, dan tiga aturan NIDN hanya nilai sementara yang tidak di-commit): `legacy:migrate` kode keluar 0,
durasi seluruh migrasi 55 detik; `legacy:verify` kode keluar 0, 16 detik (keduanya termasuk menyalakan container runner;
hasil jalan terakhir, sesudah pemeriksa isian luaran diperketat). Hitungan MIG-5: `publication_histories` 296, `articles` 384, `meeting_histories` 139, `books` 10, `pks` 5,
`intellectual_properties` 157, `prototypes` 88, jumlahnya 1.079 ke 1.079 `research_outputs`; file bukti 693 baris sumber ke 0
(semua `missing_file` karena storage kosong, ditambah 10 buku `rejected_file`); `posts` 13 ke 13 pengumuman (1 post tanpa
file disembunyikan), `post_files` 15 ke 0 lampiran (`missing_file`); `user_activity_logs` 34.111 ke 34.111 entri
`activity_log`, 156.284 GET/HEAD dalam satu temuan `not_migrated`. Temuan MIG-5: `missing_file` 693, `rejected_file` 10,
`invalid_value` 62 (44 URL publikasi, 9 tahun publikasi, 7 URL artikel, 2 pertemuan dengan `tahun` kosong di v1), `derived_value` 64 (58 HKI bertanggal file
tertua, 5 tahun publikasi dari teks lebih panjang, 1 post tersembunyi), `not_migrated` 1. Pemeriksaan: tanpa kegagalan,
pelanggaran invarian, atau selisih tanpa penjelasan; `accepted_exception` 1.015 (`invarian-luaran` 794: 533 isian wajib
tanpa sumber v1 (384 artikel, 139 pertemuan, 10 buku), 11 "nilai v1 kosong atau tidak sah, dikosongkan" (9 tahun publikasi,
2 tahun pertemuan), 245 HKI dan prototipe tanpa file bukti, 5 PKS pada Penelitian; `invarian-pengajuan` 41 pengajuan
aktif ganda v1; `invarian-review` 180 diputus tanpa reviewer aktif); 25 contoh uji pemilik; 5 tabel v1 kosong tidak
diperiksa. Cocok dengan fakta rencana (1.079 luaran, 13 pengumuman, 34.111 aktivitas, 14 tahun tidak bersih, 58 HKI tanpa
tanggal); URL artikel yang dikosongkan 7, bukan 3, karena batasan `FILTER_VALIDATE_URL` di atas.

Jalan ulang sesudah rekonsiliasi hitungan baris diperketat (baris bertemuan yang tertulis tidak lagi dihitung dilewati, dan
`post_files` ikut diperiksa): `legacy:migrate` kode keluar 0, 60 detik; `legacy:verify` kode keluar 0, 16 detik; hitungan dan
temuan sama dengan di atas, tanpa selisih tanpa penjelasan. Ke-15 `post_files` yang tidak menjadi lampiran dijelaskan oleh
15 temuan `missing_file`.

Sebelum pemeriksa isian luaran diperketat, `legacy:verify` menerima setiap isian wajib luaran yang kosong, sehingga hilangnya
`journal_type` pada 296 publikasi (bug kedua di bawah) lolos. Sesudah diperketat, jalan ulang menemukan 2 pertemuan v1 dengan
`tahun` kosong yang tidak dilaporkan langkah `luaran` (B34); kini dilaporkan `invalid_value` dan diterima pemeriksaan.

Dua bug ditemukan dan diperbaiki dengan test: test ujung ke ujung `legacy:verify` menemukan isian Skema wajib yang tidak
pernah ditulis (setiap pengajuan terkirim melanggar BR-SM-02 dan pengajuan Perlu Revisi tidak bisa dikirim ulang; keputusan
builder MIG-3 butir 3), dan latihan menemukan bahwa nama jenis jurnal di dump adalah "Jurnal Internasional" dan "Jurnal
Nasional", sehingga ke-296 publikasi kehilangan `journal_type`. Penyalinan file luaran dan lampiran belum dilatih pada
storage v1 asli (P4); latihan resmi di staging menunggu P13.

**Latihan sisa migrasi 2026-11-29 pada dump asli** (target `simpas_migrasi` kosong, storage v1 berupa direktori kosong
dengan `private/` dan `public/books/`; **tanpa nilai sementara**: `schemes.php` dan `period_dates.php` kosong, `rules.php`
berisi tiga perbaikan NIDN yang di-commit): `legacy:migrate` kode keluar 0, 62 detik; `legacy:verify` kode keluar 0,
21 detik. Batas 21 skema aktif diturunkan (anggota 8 untuk kategori All Skema 2026, 10 untuk Mandiri dan Kemitraan, 3 untuk
Pascasarjana), kalender enam periode aktif dan periode #6, #7 (`can_update_luaran`) diturunkan, 7 komponen RAB bawaan
dinonaktifkan (`retired_reference`), tidak ada lagi `duplicate_nidn`, golongan jenis BIMA dilaporkan kosong. RAB 27.403
baris ke 27.403 dengan peta id lengkap. 10 file buku kini `missing_file` (storage kosong), bukan `rejected_file`.
Pemeriksaan: tanpa kegagalan, pelanggaran invarian, atau selisih tanpa penjelasan; `accepted_exception` 1.015,
`owner_sample` 25, 5 tabel v1 kosong dalam satu baris "tidak diperiksa". `invarian-akses` 5,3 detik dengan 3.652 kueri
(tetap memanggil `isAccessibleBy()` yang sebenarnya, B38).

## Mengambil data v1

Satu-satunya tempat perintah pengambilan data v1 (B39); runbook hari pindah dan latihan menunjuk ke sini. `<server-v1>`,
`<user>`, `<db-v1>`, dan path adalah placeholder: isi dengan nilai sebenarnya, jangan menuliskannya ke repo. Simpan hasilnya di
luar checkout (mis. `/srv/migrasi-v1/`): dump dan storage berisi data pribadi.

```bash
mysqldump --single-transaction --routines <db-v1> > simpas.sql                                   # di server v1
scp <user>@<server-v1>:simpas.sql /srv/migrasi-v1/simpas.sql                                      # di mesin migrasi
rsync -a --delete <user>@<server-v1>:/path/simpas/storage/app/private/ /srv/migrasi-v1/storage-v1/private/
rsync -a --delete <user>@<server-v1>:/path/simpas/storage/app/public/books/ /srv/migrasi-v1/storage-v1/public/books/
```

`scp` dan `rsync` berjalan di mesin migrasi dan hanya membaca dari v1; tidak ada yang dipasang atau dijalankan di server v1.
Semua perintah boleh diulang; pada hari pindah cukup jalankan lagi. Baris `public/books` untuk file buku v1, yang tersimpan di
disk public v1 (`books/<waktu>_<nama asli>`, B33). Hanya `public/books` yang disalin dari disk public: lampiran pengumuman v1 ada
di `private/`, dan isi lain disk public v1 tidak dirujuk tabel mana pun.

## File v1

Unggahan v1 (mis. foto profil) hidup di storage v1, bukan di database. Migrasi menyalinnya dari salinan
hanya-baca, jadi runner tidak pernah menyentuh storage v1 yang asli.

1. Tarik storage dari server v1 dengan dua perintah `rsync` di bagian [Mengambil data v1](#mengambil-data-v1).

2. Pasang salinan itu ke runner hanya-baca dan tunjuk lewat env (mount `:ro` membuat sumber file tidak bisa ditulis):

   ```bash
   -v /path/lokal/storage-v1:/legacy-storage:ro -e LEGACY_STORAGE_PATH=/legacy-storage
   ```

3. File yang dirujuk masuk ke `storage/app/private/legacy/` (buku: `legacy/books/<id baris>-<nama aman>`, karena nama
   aslinya memuat spasi dan kurung); manifestnya (jalur sumber dan target, ukuran, SHA-256,
   status `copied`/`missing`/`rejected`) ada di tabel `legacy_files`. Jalur dan isi file tidak pernah masuk laporan,
   hanya temuan `missing_file` dan `rejected_file` per baris dan kolom. `LEGACY_STORAGE_PATH` yang kosong atau
   bukan direktori membuat jalan gagal di `persiapan`.
4. Salinan storage berisi data pribadi: jangan simpan di dalam repo.

## Latihan staging

Latihan penuh yang terukur di VM staging dijalankan satu perintah dari akar checkout:

```bash
scripts/staging/migrate-v1.sh <dump.sql> <storage-v1-dir>
```

Skrip membuat database v2 segar, memulihkan dump ke container v1, menjalankan `legacy:profile`, `legacy:migrate`, dan
`legacy:verify`, mencatat durasi tiap tahap, lalu membuang container v1. Situs dibiarkan dalam perawatan dan worker mati;
URL bypass dicetak segera sesudah situs masuk perawatan, dan bersama ringkasan (durasi, path laporan) di akhir, juga bila
sebuah tahap gagal. Langkah lengkap, persiapan, dan hari pindah ada di
[`docs/runbook/hari-pindah-migrasi-v1.md`](../../docs/runbook/hari-pindah-migrasi-v1.md). Ujinya dengan `docker` palsu:
`bash tests/scripts/migrate-v1-test.sh`.

## Berhenti dan membuang

Berhenti sementara (volume data tetap ada):

```bash
docker compose -f docker/legacy-migration/compose.yml stop legacy-db
```

Menyalakan lagi dari volume yang sudah dipulihkan: `docker compose -f docker/legacy-migration/compose.yml start legacy-db`.

Setelah migrasi selesai, buang container dan volume:

```bash
docker compose -f docker/legacy-migration/compose.yml down -v
```
