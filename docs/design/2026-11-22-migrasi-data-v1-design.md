# Desain: Migrasi Data SIMPAS v1 ke v2

**Tanggal:** 2026-11-22
**Status:** Draf, menunggu persetujuan pemilik
**Menindaklanjuti:** [ADR 0010](../adr/0010-defer-legacy-data-migration.md) (ETL ditunda sampai skema v2 stabil)

---

## 1. Maksud

SIMPAS v1 (`../evolusi-simpas`, Laravel + Blade + MariaDB) akan diganti v2. Semua data v1
harus pindah ke v2 dan **bisa lanjut diproses penuh**: pengajuan yang sedang berjalan
dilanjutkan di v2 dari tahap yang sama (review, revisi, monev 70%/100%, luaran), dan
pengajuan lama tetap utuh sebagai riwayat. File unggahan ikut pindah dan bisa diunduh dari
tempat yang sama di layar v2.

Ukuran keberhasilan: pada hari v2 dibuka, dosen, reviewer, dan admin melanjutkan pekerjaan
tanpa mengunggah ulang, tanpa reset password, dan tanpa ada data yang hilang diam-diam.

## 2. Sasaran, bukan sasaran, anti-sasaran

**Sasaran**

- Seluruh pengguna, profil, pengajuan, anggota, mitra, RAB, review, revisi, monev, luaran,
  dan pengumuman v1 masuk ke tabel v2 yang benar.
- Semua file yang dirujuk database v1 tersalin dan terverifikasi (ada + checksum cocok).
- Pengguna login dengan password lama (hash bcrypt v1 dipakai apa adanya).
- Migrasi bisa dijalankan berulang dari nol dengan hasil yang sama (untuk latihan).
- Setiap baris v1 yang tidak bisa dimigrasikan muncul di laporan, dengan alasannya.

**Bukan sasaran**

- Sinkronisasi dua arah atau bertahap. Migrasi final dijalankan **sekali**, saat v1 ditutup
  sementara (keputusan pemilik 2026-11-22).
- Merapikan isi data (judul salah ketik, nama ganda). Data dipindah apa adanya kecuali yang
  melanggar aturan v2.
- Mengadopsi kolom v1 yang tidak ada di DDD (SINTA ID, Scopus ID, NIP, jabatan, dsb). Kolom
  itu disimpan di arsip mentah (§6.6), tidak menjadi fitur. NIDN **bukan** termasuk di sini:
  v2 punya `user_profiles.nidn` (unik, BR-IAM-02), jadi NIDN dimigrasikan. Di v1 ada 79 NIDN
  kosong dan 6 nilai ganda; semuanya masuk laporan profil data.

**Anti-sasaran** (gagal walau "jalan")

- Ada email atau notifikasi terkirim ke pengguna selama migrasi.
- Data atau file yang tidak cocok dibuang diam-diam, atau dipaksa masuk dengan nilai karangan.
- Pengajuan masuk ke keadaan yang tidak mungkin dicapai lewat alur v2 tanpa ketahuan.
- Dump atau file berisi data pribadi tertinggal di repo, staging publik, atau log.

## 3. Fakta sumber

| Hal | Temuan |
| --- | --- |
| Dump | `../evolusi-simpas/database/existing/simpas.sql` (MariaDB 10.11, 127 MB, diambil 2026-09-26). `old-simpas.sql` adalah v0; v1 sudah menyerapnya lewat seeder ber-koneksi `simpas_lama` (v1: 592 user, 2.173 pengajuan; v0: 394 user, 1.340 pengajuan). **Sumber migrasi hanya `simpas.sql`**; v0 hanya pembanding saat menelusuri anomali. |
| Volume | `user_activity_logs` 190 rb, `submission_evaluations` 58 rb, `answers` 48 rb, `submission_budget_plans` 27 rb, `submission_additional_files` 13 rb, `submission_student_members` 7 rb, `submission_members` 5,6 rb, `submission_revisions` 4,8 rb, `submission_monevs` 2,9 rb, `submission_partners` 2,8 rb, `submissions` 2,2 rb. |
| File | Disk `local` v1 (`storage/app/`). Database menyimpan path relatif `private/<kategori>/<id>/<hash>.<ext>`. Sekitar 18.400 rujukan: lampiran tahap 13.235, proposal 1.813, revisi 1.750, perbaikan revisi 722, riwayat publikasi 296, avatar 199, HKI 169, riwayat pertemuan 139, prototipe 69, pengumuman 15, PKS 5. Tidak ada rujukan ke `old_simpas_storage`. `file_types` jenis "URL" (id 29, 30) menyimpan tautan, bukan file. |
| Periode berjalan | Beberapa periode 2026 masih buka (Skema Mandiri dan Pascasarjana sampai 31 Des 2026, Kemitraan Batch 2 sampai 30 Nov 2026), jadi pasti ada pengajuan di tengah alur. |
| Kualitas | Migrasi v0→v1 meninggalkan cacat. Contoh: `user_profiles` id 2 kolomnya bergeser (nama file `.png` masuk `kedaireka_id`). |
| Status v1 | `submission_statuses`: Sedang Direvisi, Disetujui, Ditolak, Menunggu Persetujuan, Telah Direvisi. Monev: Lolos, Tidak Lolos, Belum Dimonev, Sudah Dimonev, Monev Diubah. Revisi bernomor ke-1 s.d. ke-5. |
| Monev v1 | Status `submission_monevs` menggambarkan sisi **reviewer**: Belum Dimonev = reviewer ditugaskan tapi belum menjawab; Sudah Dimonev = reviewer sudah mengisi kuesioner (`answers` milik reviewer); Monev Diubah = reviewer mengubah jawabannya. `submission_monevs.is_submitted` bernilai 0 di semua 2.904 baris. File laporan peneliti di `submission_additional_files` tidak tertaut ke baris monev; hanya nama `file_types` (70% / 100%) yang menunjukkan siklusnya. Hasil Lolos 1.327, Tidak Lolos 998. |
| Tanggal periode v1 | Hanya `open_time`, `close_time`, dan satu `last_progress_time`. Tidak ada batas Monev I/II terpisah; aktif-tidaknya monev diatur sakelar global `monevs.is_active`. |
| Tabel sumber lain | `submission_outers` (sumber target luaran), `budget_plan_outers` (punya `file_path`), `submission_categories` + `scheme_submission_categories` (satu-satunya tautan periode ke skema), `educational_backgrounds`, `access_rights`. |
| Pengguna | 54 user dengan `email_verified_at` kosong, 146 user tanpa profil, 32 user tanpa peran, ±199 avatar. |
| Peran v1 | Super Admin, Admin, Ketua Jurusan, Kepala Program Studi, Penjamin Mutu, Dosen, Tenaga Kependidikan, Dekan. |
| Target v2 | PostgreSQL. Unggahan privat di disk `local` (`storage/app/private`, `App\Support\PrivateUploadDisk`). Pengajuan = `form_submissions` + `form_field_responses` di atas Form/fase/field berversi; monev adalah `form_submissions` anak lewat `parent_submission_id` (DDD Monev); luaran = `research_outputs` (JSONB `metadata`) + `research_output_files`. Image produksi v2 tidak memuat `pdo_mysql`. |

## 4. Pendekatan

Ketiganya membaca dump yang sama dari container MariaDB sementara, lewat perintah artisan di
repo v2. Bedanya pada cara menulis ke v2.

**A. Salin keadaan akhir (dipilih pemilik, 2026-11-22).** Setiap rekaman ditulis langsung
dalam keadaan terakhirnya di v1, dengan timestamp asli. Kode domain v2 (Action, event,
listener, notifikasi) tidak dijalankan. Setelah itu pemeriksa invarian menguji hasilnya
terhadap business rule v2 dan melaporkan pelanggaran. Cepat, riwayat tanggal utuh, mudah
diulang, tidak ada email. Konsekuensinya: status ditulis tanpa `transitionTo()`, sehingga
perlu ADR sebagai pengecualian resmi (§7).

**B. Putar ulang riwayat lewat Action v2 (ditolak).** Hasil dijamin sah, tapi v1 tidak
menyimpan data yang dibutuhkan Action v2 (putaran review, keputusan operator per
[ADR 0018](../adr/0018-review-outcome-at-round-end-operator-approves.md)). Banyak pengajuan
akan gagal diputar, butuh jam palsu dan pemadaman notifikasi, dan lambat. Masalah intinya
tidak bisa diselesaikan dengan kode.

**C. Campuran A untuk yang selesai, B untuk yang berjalan (ditolak).** Dua mesin berarti dua
kali kerja dan dua sumber bug, dan pengajuan berjalan justru yang paling rawan gagal diputar.

## 5. Keputusan pemilik

1. Data lama harus bisa lanjut diproses penuh di v2, bukan sekadar arsip baca.
2. Migrasi final sekali jalan; v1 boleh ditutup sementara (mis. satu akhir pekan).
3. Pendekatan A.
4. **Status akun:** semua user aktif v1 dianggap sudah terverifikasi (profil `verified`,
   `email_verified_at` diisi bila kosong), karena akunnya sudah bertahun-tahun dipakai di
   produksi. Syarat profil lengkap (BR-IAM-03: telepon, keahlian, foto) tetap berlaku seperti
   biasa, yaitu saat membuat pengajuan baru; pengajuan lama tetap bisa dilanjutkan.
5. **Hasil monev** Lolos / Tidak Lolos disimpan sebagai isian di Form Evaluasi Monev versi v1,
   sebagai informasi. Hasil itu tidak menghentikan siklus berikutnya.
6. **Tanggal monev** periode yang masih aktif diisi pemilik / admin LPPM dalam satu tabel
   sebelum hari pindah (§6.8). Periode yang sudah lewat ditutup otomatis.
7. **Pengajuan ganda** (17 kasus BR-SM-01) masuk apa adanya lewat pengecualian khusus data
   hasil migrasi; aturannya tetap berlaku untuk pengajuan baru.
8. **Status menggantung** (±69 pengajuan di periode lama) dipindah apa adanya; operator
   menerima daftarnya untuk ditutup manual.
9. **Review yang sedang berjalan** (±9 pengajuan): riwayat revisi dipindah sebagai riwayat,
   operator membuka ulang putaran review secara manual di v2. Migrasi tidak merekonstruksi
   putaran review yang masih terbuka.

(Butir 4–9: pemilik mengikuti semua rekomendasi, 2026-11-22.)

## 6. Desain

### 6.1 Bentuk alat

- Satu perintah `php artisan legacy:migrate` di repo v2, kode di `app/LegacyMigration/`
  (otomatis tier strict PHPStan). Satu kelas per langkah (`MigrateUsers`, `MigrateSubmissions`,
  ...), dijalankan berurutan sesuai dependensi FK. Opsi `--only=<langkah>` untuk debugging dan
  `--report=<path>`.
- Koneksi sumber `legacy` (driver `mariadb`) ke container MariaDB sementara tempat dump
  di-restore. `pdo_mysql` hanya dipasang di image/stage khusus migrasi, **bukan** di image
  produksi.
- **Dijalankan ke database v2 yang kosong** (sesudah `migrate` + seeder acuan). Mengulang =
  buang database, buat lagi, jalankan lagi. Ini lebih sederhana dan lebih bisa dipercaya
  daripada upsert idempoten, dan cocok dengan keputusan sekali jalan.
- Tabel `legacy_id_maps (source_table, source_id, target_table, target_id)` mencatat setiap
  pemetaan id. Langkah berikutnya mencari FK lewat tabel ini, tidak pernah menebak lewat nama
  atau email. Tabel ini dipertahankan sesudah go-live untuk penelusuran ("pengajuan v1 #1016
  sekarang yang mana?").
- Id v2 baru (sequence), bukan id v1, supaya data uji dan sequence tidak bentrok.
- Menulis lewat query builder dengan insert bertumpuk (batch), di dalam transaksi per langkah.
  Event model dimatikan selama migrasi (`Model::withoutEvents` atau insert lewat query
  builder) supaya tidak ada observer, audit, atau notifikasi yang terpicu.

### 6.2 Urutan langkah

1. **Data acuan.** Fakultas & prodi → `organizations` (+ `faculties`/`study_programs`),
   jenis pengajuan, jenis & skema, TKT, fokus riset, komponen RAB, jenis luaran. Data acuan
   yang sudah ada di seeder v2 dipetakan, bukan digandakan.
2. **Identitas.** `users` (hash password dibawa apa adanya; `user_statuses` → `is_active`;
   `email_verified_at` kosong diisi waktu migrasi untuk user aktif, §5 butir 4),
   `user_profiles` (nama, NIDN, prodi/organisasi, telepon, avatar; `verification_status =
   verified` untuk user aktif), peran, `reviewers`. User tanpa profil (146) dibuatkan profil
   minimal dari data user; user tanpa peran (32) masuk laporan.
   **Peran pejabat** _(keputusan builder)_: di v1, Kepala/Koordinator Program Studi melihat
   pengajuan prodinya, Ketua Jurusan melihat pengajuan jurusannya, dan Penjamin Mutu melihat
   seluruh riwayat. Selain itu mereka juga dosen pengusul. v2 belum punya peran pemantau
   seperti itu, jadi mereka dimigrasikan sebagai **peneliti** di organisasinya, sehingga
   pengajuan mereka sendiri tetap jalan. Peran v1-nya tersimpan di `legacy_records`. Layar
   pemantauan untuk pejabat adalah fitur baru di luar migrasi, dicatat sebagai M7 di catatan
   terpusat.
3. **Form versi v1** (§6.3).
4. **Periode.** `submission_periods` → periode/jadwal v2 dengan tanggal buka dan tutup dari
   `open_time`/`close_time`, dipaku ke versi Form v1. Skema per periode diambil dari
   `submission_categories` + `scheme_submission_categories`. Tanggal monev (Batas Monev I/II,
   evaluasi, revisi, luaran) untuk periode yang masih aktif dibaca dari berkas tanggal yang
   diisi pemilik (§6.8); periode lain mendapat tanggal yang sudah lewat
   (`last_progress_time`) sehingga langkahnya tertutup. Periode aktif tanpa baris di berkas
   tanggal menghentikan migrasi dengan pesan jelas, bukan diam-diam tertutup.
5. **Pengajuan.** `submissions` → `form_submissions` (`title`, `status`, `is_submitted`,
   skema, TKT, fokus riset, periode, `submitted_by`) + `form_field_responses` (abstrak, kata
   kunci, versi bahasa Inggris, file proposal, dsb) + `research_members`, `student_members`,
   `submission_partners`, `budget_line_items` (termasuk file `budget_plan_outers`),
   `submission_target_outputs` (dari `submission_outers`).
   Anggota v1 yang sudah menyetujui → `active`. Yang Menunggu Persetujuan (13) atau Ditolak
   (28) → `inactive`, sehingga tidak mendapat akses (BR-SM-07). _(Keputusan builder.)_
6. **Review & revisi.** `reviewers`/penugasan → `submission_reviewers` +
   `reviewer_form_assignments`; `submission_evaluations` → `review_form_responses` +
   `review_form_field_responses` di atas Form Evaluasi versi v1 (dibangkitkan dari
   `evaluation_components`/`evaluation_indicators`/`scale_definitions`); `submission_revisions`,
   `reviewer_submission_revisions`, `revision_fixes` → putaran review **selesai** dan
   perbaikan v2, sebagai riwayat. Putaran yang masih terbuka di v1 (±9 pengajuan di periode
   aktif) tidak direkonstruksi: pengajuannya masuk dengan statusnya, reviewer tetap
   ditugaskan, dan operator membuka putaran baru secara manual (§5 butir 9). Daftarnya masuk
   laporan.
7. **Monev.** `monevs`, `submission_monevs` → `form_submissions` anak (`parent_submission_id`)
   pada langkah monev Form v1; `questionnaire_forms`/`questions`/`choices`/`answers` → isian
   form evaluasi monev, termasuk satu isian informasi "Hasil Monev" (Lolos / Tidak Lolos)
   yang tidak menghentikan siklus berikutnya (§5 butir 5); `submission_additional_files` → field file pada langkah yang sesuai
   jenisnya (`file_types`).
8. **Luaran.** `articles`, `books`, `intellectual_properties` (+files), `prototypes` (+files),
   `pks`, `meeting_histories`, `publication_histories` → `research_outputs` +
   `research_output_files`.
9. **Pengumuman.** `posts`, `post_files` → `announcements`, `announcement_files`.
10. **Riwayat aktivitas.** `user_activity_logs` → log audit v2 (§6.6).
11. **File** (§6.5).
12. **Pemeriksaan & laporan** (§6.7).

Tabel teknis v1 tidak dimigrasikan: `cache*`, `jobs`, `job_batches`, `failed_jobs`,
`sessions`, `password_reset_tokens`, `migrations`.

### 6.3 Form versi v1

Pengajuan v2 butuh Form + fase + field. Migrasi **membangkitkan Form versi v1**, satu per
jenis pengajuan v1 (Penelitian, Pengabdian, BIMA, Penelitian Berbasis Luaran, Penelitian
Kemitraan, Pengmas Kemitraan 2026), yang strukturnya meniru v1:

- Langkah pengajuan dengan field untuk setiap kolom isian `submissions` (judul, abstrak, kata
  kunci, judul/abstrak/kata kunci bahasa Inggris, telepon, dana pribadi, dana lain, file
  proposal) dan komponen tetap v2 (anggota, mahasiswa, mitra, RAB, target luaran).
- Langkah review, revisi, Monev I (70%), Evaluasi Monev I, Monev II (100%), Evaluasi
  Monev II, sesuai pola di DDD Monev, dengan field file dari `file_types` yang memang dipakai
  jenis itu (mis. Laporan Kemajuan 70%, SPJ 70%, Logbook 100%, BAST).
- Langsung **terbit** dan **dipaku** sebagai versi 1, sehingga mekanisme versi v2 (K1, ADR 0019)
  melindungi pengajuan lama bila admin kemudian mengubah form.
- Form v1 dipakai hanya oleh data hasil migrasi. Periode baru setelah go-live memakai form
  yang dirancang admin di v2. Jenis file yang hanya muncul di v1 tetap bisa dibaca.

Struktur pastinya diturunkan dari data: field file dibuat hanya untuk `file_types` yang
benar-benar punya baris di `submission_additional_files` untuk jenis pengajuan tersebut.

### 6.4 Pemetaan status

Status ditulis langsung sesuai keadaan akhir (pengecualian resmi, §7), mengikuti tabel ini.
Builder menyempurnakannya setelah profil data (§6.7), dan setiap kombinasi yang tidak
tercakup masuk laporan, tidak ditebak.

| v1 | Kondisi tambahan | v2 |
| --- | --- | --- |
| `is_submitted = 0` | status bukan Disetujui | `Draft` |
| `is_submitted = 0` | status Disetujui (6 baris) | `Approved`; keputusan admin menang atas bendera. _(Keputusan builder.)_ |
| Menunggu Persetujuan | belum ada evaluasi | `Submitted` |
| Menunggu Persetujuan | ada evaluasi reviewer | `UnderReview` |
| Sedang Direvisi | | `NeedsRevision` |
| Telah Direvisi | | `Resubmitted` |
| Disetujui | | `Approved` (+ status monev pada pengajuan anak) |
| Ditolak | | `Rejected` |

Status yang menggantung di periode lama (Sedang Direvisi, Menunggu Persetujuan, Telah
Direvisi; ±69 pengajuan) dipetakan apa adanya dengan tabel di atas, lalu dicantumkan di
daftar tindak lanjut operator di laporan (§5 butir 8).

Monev: status v1 adalah keadaan **evaluasi reviewer**, bukan laporan peneliti (§3). Belum
Dimonev → reviewer ditugaskan, evaluasi belum diisi; Sudah Dimonev dan Monev Diubah →
evaluasi reviewer terkirim (jawaban terakhir yang dipakai). Laporan peneliti diturunkan dari
file `submission_additional_files` per siklus menurut jenis file 70% / 100%. Tempat hasil
Lolos / Tidak Lolos: lihat §9.

### 6.5 File

1. Di server v1, folder `storage/app/private` dikemas dan disalin ke server v2 dengan `rsync`
   (bisa diulang, hanya mengirim yang berubah). Untuk latihan, salinan diambil lebih dulu;
   pada hari pindah cukup `rsync` ulang sehingga hanya selisihnya yang terkirim.
2. File ditempatkan di disk privat v2 dengan awalan baru `legacy/`: path v1
   `private/submission_additional_files/327/x.pdf` → path v2
   `legacy/submission_additional_files/327/x.pdf`. Awalan memisahkan file v1 dari direktori v2
   (`research-outputs/`, `review-attachments/`, ...) sehingga tidak ada tabrakan nama, dan
   asal file terlihat jelas.
3. Hanya file yang **dirujuk** database yang dipindah ke disk v2. File di folder v1 tanpa
   rujukan (yatim) dicatat di laporan dan tidak disalin.
4. Untuk setiap rujukan: cek file ada, hitung SHA-256, simpan di manifest (`path`, ukuran,
   checksum, sumber tabel/id). Hanya `research_output_files` yang punya kolom
   `original_name`/`size`; untuk file itu nama dibangkitkan dari jenis luaran + ekstensi karena
   v1 tidak menyimpan nama asli. File pengajuan di v2 hanya berupa path di
   `form_field_responses.value` dan diunduh sebagai `basename($path)`, sama seperti unggahan v2
   biasa, jadi tidak ada nama yang dibangkitkan.
5. Rujukan tanpa file: baris tetap dimigrasikan, field file dikosongkan, dan rujukan masuk
   laporan "file hilang". Tidak pernah membuat file palsu.
6. `file_types` jenis URL (`file_url`) dimigrasikan sebagai tautan, bukan file.
7. Avatar (`private/avatar/`) → foto profil v2 (aturan v2: jpg/png ≤ 2 MB; yang melanggar
   dilaporkan, tidak dikonversi diam-diam).
8. Semua file diunduh lewat route unduh ber-scope v2 yang sudah ada; file v1 tidak pernah
   publik.

### 6.6 Data yang tidak punya tempat di v2

- **Arsip mentah.** Tabel `legacy_records (source_table, source_id, payload jsonb)` menyimpan
  baris sumber utuh untuk tabel yang dimigrasikan. Kolom v1 tanpa padanan di DDD (SINTA,
  Scopus, Google Scholar, Kedaireka, NIP, NIDN, pangkat, jabatan, lab, alamat, riwayat
  pendidikan) tidak hilang, tapi juga tidak menjadi fitur. Dipakai untuk penelusuran dan
  keputusan pemilik di kemudian hari.
- **Riwayat aktivitas.** `user_activity_logs` adalah log HTTP mentah (url, method,
  `request_payload` = seluruh isi request tanpa disamarkan, `response_body`); 43 baris memuat
  kunci password. Yang dimigrasikan hanya pengguna, method, url, dan waktu, ke log audit v2
  dengan penanda sumber v1. `request_payload` dan `response_body` **dibuang**, termasuk dari
  `legacy_records`, dan tidak pernah disalin ke server v2. _(Keputusan builder, demi §6.9.)_
  Teks dari log v1 tidak boleh dipakai sebagai kunci logika (lihat B18 di catatan terpusat).

### 6.7 Kualitas dan pemeriksaan

**Sebelum migrasi: profil data** (`legacy:profile`, baca saja). Melaporkan:

- FK yatim (pengajuan tanpa user, anggota tanpa profil, dst);
- email ganda atau tidak sah;
- kolom wajib v2 yang kosong di v1;
- nilai yang tampak bergeser kolom (heuristik: nama file di kolom ID, angka di kolom nama);
- kombinasi status yang tidak ada di tabel §6.4;
- rujukan file yang tidak ditemukan.

Setiap temuan diberi keputusan (perbaiki di sumber, petakan khusus, atau lewati dengan
alasan) di satu berkas aturan yang ikut repo, supaya migrasi ulang memberi hasil sama.

**Sesudah migrasi: rekonsiliasi.**

- Jumlah baris sumber vs target per pemetaan, dengan selisih yang semuanya terjelaskan di
  laporan.
- Jumlah total `total_dana` dan RAB per periode sama.
- Distribusi status per periode sama dengan v1.
- Jumlah file dan checksum cocok dengan manifest.

**Pemeriksa invarian.** Menjalankan aturan v2 atas hasil migrasi: status vs isian wajib,
monev hanya pada pengajuan `Approved`, setiap pengajuan punya pengusul aktif, akses
ber-scope (BR-SM-07), dsb. Pelanggaran dilaporkan.

**Uji pemilik.** Daftar ±20 pengajuan contoh yang mencakup setiap status dan jenis
pengajuan, dibandingkan berdampingan v1 vs v2, ditambah login dengan beberapa akun nyata
memakai password lama.

**Test otomatis.** Pest dengan fixture dump kecil buatan (bukan data asli) untuk tiap
langkah, termasuk kasus kotor (FK yatim, kolom bergeser, file hilang).

### 6.8 Latihan dan hari pindah

**Latihan.** Migrasi dijalankan penuh di staging dengan dump terbaru, berulang sampai
laporan bersih dan durasinya terukur. Setidaknya satu latihan memakai dump dan salinan
storage yang diambil dengan prosedur hari pindah yang sama persis.

**Hari pindah (runbook):**

0. Pemilik / admin LPPM mengisi **berkas tanggal monev** (satu baris per periode aktif:
   Batas Monev I, Batas Monev II, dan tanggal evaluasi/revisi/luaran yang dibutuhkan Form
   v1). Builder menyediakan templatnya, terisi daftar periode aktif dari dump terakhir.
1. Umumkan jadwal penutupan ke pengguna jauh hari.
2. v1 masuk mode perawatan (`php artisan down`); tidak ada tulisan baru.
3. Ambil dump final dan `rsync` final folder storage.
4. Database v2 produksi dibuat segar, `legacy:profile`, lalu `legacy:migrate`.
5. Rekonsiliasi, pemeriksa invarian, dan uji pemilik. Operator menerima daftar tindak
   lanjut: status menggantung (±69) dan review yang harus dibuka ulang (±9).
6. **Go / no-go** oleh pemilik. Kalau no-go: v1 dinyalakan lagi seperti semula, tidak ada
   yang hilang karena v1 tidak pernah disentuh.
7. Go: v2 dibuka. v1 tetap hidup **read-only** di alamat terpisah selama masa transisi
   sebagai rujukan, lalu dimatikan.

### 6.9 Keamanan data

- Dump dan folder storage berisi data pribadi: tidak pernah masuk git (`/database/*.sql`
  sudah di-`.gitignore`), tidak pernah ke environment publik.
- Container MariaDB sementara hanya bisa diakses lokal dan dihapus setelah migrasi.
- Laporan migrasi menyebut id dan nama tabel, bukan isi data pribadi.

## 7. ADR yang perlu ditulis

**ADR 0020: Migrasi v1 menulis keadaan akhir tanpa `transitionTo()`.** Pengecualian resmi
atas aturan "status hanya berubah lewat `transitionTo()`", hanya untuk `app/LegacyMigration/`,
dengan alasan: yang ditulis adalah rekaman historis baru, bukan perubahan status, dan
memutar ulang tidak mungkin (§4 B). Pagar pengamannya: pemeriksa invarian wajib lolos.
Pemeriksa itu mengecualikan aturan "fase `needs_review` tanpa reviewer tetap SUBMITTED"
(ADR 0017) untuk pengajuan hasil migrasi yang sudah diputus di v1 (169 Disetujui dan 11
Ditolak tanpa penugasan reviewer): keputusannya sah di v1 dan tidak dibuka ulang.
_(Keputusan builder.)_

ADR yang sama mencatat pengecualian BR-SM-01 (§5 butir 7). Caranya: kolom baru
`form_submissions.legacy_id` (nullable, id pengajuan v1), dan index parsial
`one_active_submission_per_period_scheme` ditambah syarat `legacy_id IS NULL`. Pengajuan
baru (tanpa `legacy_id`) tetap terkena aturan penuh. Kolom ini juga mempermudah penelusuran
dari layar tanpa join ke `legacy_id_maps`. _(Keputusan builder.)_

## 8. Yang diserahkan ke builder

- Pemetaan kolom per tabel secara rinci, termasuk turunan Form Evaluasi v1 dari
  komponen/indikator/skala v1.
- Penanganan RAB v1 (`budget_plan_*`) ke `budget_components`/`budget_line_items`.
- Format laporan dan manifest.
- Struktur image/stage migrasi dengan `pdo_mysql`.

## 9. Pertanyaan terbuka

Tidak ada yang menghalangi migrasi. Enam pertanyaan hasil pemeriksaan builder (M1–M6) sudah
diputuskan di §5 butir 4–9.

Di luar migrasi: **M7**, apakah v2 perlu layar pemantauan untuk Kaprodi / Ketua Jurusan /
Penjamin Mutu / Dekan seperti di v1. Ini fitur baru, tidak menghalangi migrasi, dan dicatat di
catatan terpusat.
