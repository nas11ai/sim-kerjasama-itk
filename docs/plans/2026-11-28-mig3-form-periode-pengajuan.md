# MIG-3 Form v1, Periode, Pengajuan: Rencana Implementasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `php artisan legacy:migrate` membangkitkan Form v1 per jenis pengajuan, memindahkan periode v1 beserta tanggalnya, lalu memindahkan pengajuan v1 (isian, anggota, mahasiswa, mitra, RAB, target luaran, file proposal), sehingga pengajuan v1 tampil di v2 dengan isian dan file lengkap.

**Architecture:** Delapan `Step` baru di `app/LegacyMigration/Steps/`, didaftarkan sesudah langkah MIG-2. Struktur Form v1 diturunkan dari data (`FormsV1/`) lalu ditulis lewat query builder sebagai Form, tahap, versi 1, dan langkah yang sudah terbit. Periode membaca tanggal monev periode aktif dari berkas pemilik `database/legacy/period_dates.php`. Pengajuan ditulis dalam keadaan akhirnya (ADR 0020) dengan `form_submissions.legacy_id`; index BR-SM-01 mengecualikan baris ber-`legacy_id`, sementara penjaga PHP tetap menghitungnya sehingga pengajuan baru tetap terkena aturan penuh.

**Tech Stack:** Laravel 13, PHP 8.4, PostgreSQL (target), MariaDB 10.11 (sumber), SQLite (fixture test), Pest.

**Spec:** [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) §5 butir 7–8, §6.2 langkah 3–5, §6.3, §6.4, §6.5, §6.8 · [ADR 0020](../adr/0020-migrasi-v1-menulis-keadaan-akhir.md) butir 4 · Peta: [`2026-11-23-migrasi-v1-roadmap.md`](2026-11-23-migrasi-v1-roadmap.md) · Rencana sebelumnya: [`2026-11-28-mig2-identitas-acuan-file.md`](2026-11-28-mig2-identitas-acuan-file.md) · Catatan: B29 g di [`2026-11-11-fase-reuse-catatan-bug.md`](2026-11-11-fase-reuse-catatan-bug.md)

## Fakta dari dump (2026-11-28, hanya hitungan)

| Hal | Temuan | Akibat di rencana |
| --- | --- | --- |
| Jenis pengajuan | 6: Penelitian 1.176, Pengabdian 917, Penelitian Berbasis Luaran 69, BIMA 9, Penelitian Kemitraan 1, Pengmas Kemitraan 2026 1 | Enam Form pengajuan v1, satu tahap per jenis (BR-FE-28). |
| Status | Disetujui 1.907 (6 di antaranya `is_submitted = 0`), Ditolak 163, Sedang Direvisi 57, Menunggu Persetujuan 37 (25 belum dikirim, 10 dikirim tanpa evaluasi, 2 dengan evaluasi), Telah Direvisi 9 | Tabel desain §6.4 mencakup semuanya. |
| Jenis vs skema | 18 pengajuan berjenis lain dari jenis skemanya (mis. jenis Penelitian, skema Penelitian Kemitraan) | Form dipilih dari `submissions.submission_type_id`; periode ditautkan ke tahap jenis itu juga. |
| Periode | 29 periode, 18 kategori; skema per periode lewat `submission_categories` + `scheme_submission_categories`; semua skema pengajuan ada di kategori periodenya | Tahap tertaut = jenis skema kategori ∪ jenis pengajuan di periode itu. |
| Nama periode | "2025 - Batch 1" dan "Batch 2 2026" masing-masing dua kali; `submission_periods.name` v2 unik | Nama ganda diberi akhiran. |
| Periode aktif | `last_progress_time` di depan: #24, #25, #27, #28, #29, #32 (per 2026-11-28); #27 dan #28 masih menerima pengajuan sampai 31 Des 2026 | Butuh tanggal monev dari pemilik. |
| Monev v1 | 18 baris `monevs`, semua bernama "70…" atau "100…"; Penelitian Berbasis Luaran hanya punya monev 100; BIMA dan Pengmas Kemitraan 2026 belum punya monev | Siklus diturunkan per jenis dari data. |
| File tambahan | 30 `file_types`; 17 bernama "70%" atau "100%"; 13 tanpa persen (Proposal, Surat Pernyataan…, BAST, Draft PKS, prototipe…), sebagian besar diunggah sesudah file 100%; 2 jenis URL; semua diunggah di halaman "Sedang Berjalan" v1 (sesudah disetujui) | Tidak ada file tambahan di langkah pengajuan. Field file dibuat di Form monev (diisi MIG-4). |
| Proposal | 1.813 path (1.812 pdf, 1 tanpa ekstensi), 360 pengajuan tanpa proposal, semua berawalan `private/` | Field file opsional; aturan file dokumen. |
| TKT pengajuan | v1 menyimpan kategori ("Riset Dasar", rentang "1-3"), 802 kosong; v2 `trl_id` satu level | `trl_id` kosong; kategori v1 menjadi isian teks. |
| Fokus riset | 1.278 pengajuan menunjuk 66 fokus; `keterangan` hanya terisi di fokus yang tidak dipakai | Nama fokus menjadi isian teks. |
| `total_dana` | 538 pengajuan dengan `total_dana` ≠ jumlah RAB | `total_dana` disimpan sebagai isian, RAB dipindah apa adanya. |
| Anggota | 5.585 baris: Ketua 2.022 (selalu pengusul sendiri), Disetujui 3.515, Anggota 7, Ditolak 28, Menunggu 13; 9 pasangan (pengajuan, profil) ganda | Ketua tidak menjadi `research_members`; ganda digabung. |
| Mahasiswa | 7.011 baris, 46 NIM ganda dalam satu pengajuan; `judul_ta` terisi 2.617 (v2 tanpa kolom) | Ganda dilewati; `judul_ta` hanya diarsip. |
| Mitra | 2.793 baris; 16 tanpa nama (14 kosong total) | Tanpa nama dilewati dan dilaporkan. |
| RAB | 27 rb baris; semua komponen terisi; 30 baris volume 0; 1 baris `total` ≠ volume × harga | Dipindah apa adanya. `budget_plan_outers` 0 baris (hanya diarsip). |
| Target luaran | 1.179 baris, 7 jenis (Publikasi Ilmiah, Pertemuan Ilmiah, HAKI, Prototype, Artikel LPPM, Buku, PKS) | Dipetakan ke kode `output_type_definitions`. |
| Waktu | `submissions.created_at` tertua 2018-12-27 | Jangkar waktu Form v1 (BR-FE-11). |

## Prasyarat pemilik

Ditambahkan ke [`keputusan-pemilik.md`](keputusan-pemilik.md) di Task 9, tidak menghalangi kerja:

1. **P9 Tanggal monev periode aktif** (desain §6.8 langkah 0): isi `database/legacy/period_dates.php` (dibuat Task 4, terisi enam periode aktif). Tanpa itu langkah `periode` berhenti dengan daftar id dan kunci yang kosong. Latihan memakai nilai sementara yang tidak di-commit.
2. **P10 Keputusan builder MIG-3** (daftar di bawah), boleh dibalik.

## Keputusan builder (dicatat di README dan P10; pemilik boleh membalik)

1. **Struktur tahap v1 per jenis:** Pengajuan (dinilai) → Laporan Monev 1..n (dinilai) → Unggah Luaran (tidak dinilai). Siklus = urutan persen monev yang **dipakai jenis itu** (dari nama `monevs` dan `file_types`): Penelitian, Pengabdian, Penelitian Kemitraan → 70% = Monev I, 100% = Monev II; Penelitian Berbasis Luaran → 100% = Monev I; BIMA dan Pengmas Kemitraan 2026 → tanpa monev. Data baru di dump final ikut terhitung sendiri.
2. **File tambahan tanpa persen** masuk Form monev terakhir jenis itu (sebagian besar diunggah sesudah file 100%). Bila jenis itu punya file tanpa persen tetapi tidak punya monev, dibuat satu Laporan Monev I.
3. **Field Form pengajuan v1** sama untuk keenam jenis: Judul (`submission_title`), Abstrak, Kata Kunci, ketiganya versi Bahasa Inggris, Skema (`scheme_selector`), Kategori TKT (v1), Fokus Riset, Nomor Telepon, Total Dana Diajukan, Dana Pribadi, Dana Lain, Berkas Proposal. Hanya Judul dan Skema yang wajib, supaya pengajuan berjalan (Perlu Revisi → Kirim Ulang) tidak tertahan celah data v1 (360 tanpa proposal). `jumlah_anggota`, `jumlah_lab`, `jumlah_mahasiswa`, `batas_pengecualian` hanya diarsip.
4. **TKT:** `trl_id` kosong. v1 menyimpan kategori berentang, bukan level; kategori ditulis ke isian "Kategori TKT (v1)" sebagai `"<nama> (TKT <tingkat>)"`, atau `"<nama>"` bila tingkat `-`.
5. **Form, tahap, dan langkah v1 aktif dan langsung terbit,** dengan tanggal terbit dan `created_at` = jangkar waktu (pengajuan v1 tertua). Periode #27 dan #28 masih menerima pengajuan sesudah go-live, jadi peneliti melanjutkannya di Form v1. Akses: organisasi institusi, `submissions.create` (ADR 0013).
6. **Periode:** nama v1 di-trim; nama yang muncul lebih dari sekali diberi akhiran `" (v1 #<id>)"` dan dilaporkan `derived_value`. `created_at` = `open_time`. Batas Pengiriman = `close_time`. Periode aktif bila `last_progress_time` (jam dinding Makassar) masih di depan saat langkah jalan. Periode tidak aktif: semua tanggal lain = `max(close_time, last_progress_time)` sehingga semua langkahnya tertutup. `can_update_luaran`, `can_update_member`, dan kuota kategori hanya diarsip.
7. **Pakuan:** setiap pasangan (periode, tahap tertaut) dipaku ke versi 1, `pinned_at` = `open_time`.
8. **Status:** tabel desain §6.4. Disetujui dengan `is_submitted = 0` ditulis `approved` + `is_submitted = true` (dilaporkan `derived_value`). "Ada evaluasi" = ada baris `submission_evaluations` lewat `reviewer_submission_revisions` pengajuan itu. Kombinasi lain dilaporkan `unknown_status` dan dilewati. `last_completed_step` = 7 untuk yang terkirim, 6 untuk draf (wizard berhenti di Tinjau & Kirim).
9. **Anggota:** baris yang profilnya = pengusul tidak menjadi anggota (pengusul = `submitted_by`). Disetujui dan Anggota → `active`; Menunggu Persetujuan dan Ditolak → `inactive` (desain §6.2 langkah 5). Semua `role = member` (v1 tidak mengenal co-investigator). Pasangan ganda digabung: `active` menang, lalu id terkecil.
10. **Mitra:** `institution_name` = `nama_mitra`, `contact_person` = `cp_mitra`, `description` = baris `"Jabatan: …"`, `"Alamat: …"`, `"Telepon: …"` yang terisi, dipisah baris baru.
11. **Target luaran:** Publikasi Ilmiah, Artikel LPPM → `article`; Pertemuan Ilmiah → `meeting`; HAKI → `ip`; Prototype → `prototype`; Buku → `book`; PKS → `pks`. `description` = nama jenis v1 (membedakan Publikasi Ilmiah dan Artikel LPPM). Nama lain dilaporkan `invalid_value` dan dilewati.
12. **Aturan file dokumen:** ekstensi yang bisa dieksekusi server atau browser ditolak (`php`, `php3`–`php8`, `phtml`, `phar`, `shtml`, `htaccess`, `cgi`, `pl`, `py`, `sh`, `exe`, `bat`, `js`, `html`, `htm`, `svg`); tidak ada batas ukuran (v1 sudah menerimanya, menolaknya berarti kehilangan riwayat).

## Global Constraints

- Semua constraint MIG-1 dan MIG-2 tetap berlaku: sumber hanya dibaca; logika di `app/LegacyMigration/`; tanpa `@phpstan-ignore`, baseline, `assert()`, inline `@var`, cast pembungkam; tanpa cabang `app()->environment('testing')`; **tanpa data pribadi** di repo, laporan, log, pesan exception (hanya tabel, kolom, id, kode, hitungan); dump dan storage v1 tidak pernah di-commit.
- ADR 0020 butir 2: langkah **tidak pernah** memanggil Action, `event()`, Notification, atau `Model::create()`. Tulis lewat `DB::table()`. Kueri `ChangesNoState` boleh dibaca di test, tidak di langkah.
- Setiap langkah: hormati `RuleBook` (`RuleSkip::applies()` lalu `$context->rules->apply()`), satu `RowCount` per pasangan tabel, arsipkan **sekali** setiap tabel sumber yang dibacanya. `legacy_records` unik per (tabel, id): tabel yang sudah diarsip MIG-2 (`submission_types`, `schemes`, `level_of_technology_readinesses`, `scheme_level_of_technology_readinesses`, `budget_plan_components`, `study_programs`, `user_profiles`, ...) **tidak** diarsip ulang. Tabel review (`reviewer_submission_revisions`, `submission_evaluations`) dibaca di MIG-3 tetapi diarsip MIG-4.
- Rujukan ke baris induk yang tidak dimigrasikan (dilewati aturan, yatim) → temuan `orphan_reference`, baris dilewati. Jangan `IdMap::require()` untuk rujukan yang sah bisa hilang; pakai `find()`.
- Nama langkah: `form-v1`, `periode`, `pengajuan`, `anggota`, `mahasiswa`, `mitra`, `rab`, `target-luaran`.
- Ambang kualitas keras (`quality-budget.txt`): file PHP ≤ 200 baris, method ≤ 40 baris, kompleksitas ≤ 8, ≤ 4 parameter, ≤ 4 `return`. Pecah kelas pembantu di `app/LegacyMigration/{FormsV1,Periods,Submissions}/`.
- Komentar business rule menyebut kodenya. Teks yang tampil ke pengguna (judul Form, label, nama periode) tanpa "—".
- Commit: subjek satu baris pendek, **tanpa** trailer `Co-Authored-By`.
- Worktree: `vendor/` disalin (`cp -a`), `.env` disalin, `node_modules` boleh symlink. Sebelum phpstan/pest: `free -m` ≥ 3 GB available, satu langkah berat sekali jalan, watchdog MemAvailable < 500 MB yang mematikan container.
- `$PEST` (dijalankan dari worktree):
  ```bash
  docker run --rm --network host --name mig3-pest -v /home/nas11ai/projects/valtech/sim-kerjasama-itk:/home/nas11ai/projects/valtech/sim-kerjasama-itk \
    -w "$PWD" -u "$(id -u):$(id -g)" -e DB_PORT=5433 \
    -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" -e APP_URL=http://localhost \
    simpas-ci:8.4 ./vendor/bin/pest
  ```
  Database test = database dev pemilik; setelah gate tawarkan `migrate:fresh --seed` + `db:seed --class=EndToEndFlowSeeder`.

## Review Focus

1. **Temporal Field Binding membuang isian v1.** Field yang lebih muda dari pengajuannya tidak wajib dan tidak dibaca (BR-FE-11/12). Pengajuan v1 tertua (2018) harus melihat semua isiannya dan Judul tetap wajib baginya. Dipaku di Task 3 dan Task 9.
2. **Batas aktif periode di tengah malam.** `last_progress_time` adalah jam dinding Makassar; periode yang berakhir 23:59 hari ini (Makassar) harus aktif walau jam UTC sudah lewat tengah malam kemarin atau besok. Dipaku di Task 5.
3. **BR-SM-01 untuk pengajuan baru.** Peneliti yang punya pengajuan v1 aktif di periode #27 tidak boleh mengirim pengajuan v2 kedua ke skema yang sama, walau index mengecualikan baris v1. Dipaku di Task 1.
4. **Anggota yang belum menyetujui mendapat akses.** Anggota Menunggu Persetujuan atau Ditolak tidak boleh lolos `isAccessibleBy()` (BR-SM-07). Dipaku di Task 7.
5. **Proposal berbahaya atau keluar root.** `x.php`, `private/../../.env`, atau symlink ke luar salinan storage tidak tersalin dan tidak menjadi isian; pengajuannya tetap masuk tanpa proposal dan dilaporkan. Dipaku di Task 6.

---

## File Structure

| File | Tanggung jawab |
| --- | --- |
| `database/migrations/2026_11_28_120000_add_legacy_id_to_form_submissions.php` | Kolom `legacy_id` + index BR-SM-01 baru |
| `app/Actions/FormSubmission/SubmitFormSubmission.php`, `app/Models/FormSubmission.php` (ubah) | Komentar penjaga BR-SM-01; `@property` `legacy_id` |
| `app/LegacyMigration/Profile/Checks/ActiveSubmissionConflicts.php` (ubah) | B29 g: kunci NULL tidak dikelompokkan |
| `app/LegacyMigration/Report/FindingCode.php` (ubah) | `DuplicateRow` |
| `app/LegacyMigration/FormsV1/{MonevPercent,TypeUsage,FileTypeField,V1Blueprint}.php` | Turunan struktur Form v1 dari data |
| `app/LegacyMigration/FormsV1/{SubmissionFormV1,FormWriter,PhaseWriter,FormV1,FormV1Structure}.php` | Field tetap, penulis Form/tahap, pembaca struktur (dipakai MIG-4) |
| `app/LegacyMigration/Steps/MigrateFormsV1.php` | Langkah `form-v1` |
| `app/LegacyMigration/PeriodDates.php` + `database/legacy/period_dates.php` + `Exceptions/MissingPeriodDates.php` | Tanggal monev periode aktif dari pemilik |
| `app/LegacyMigration/Periods/{LinkedTypes,PeriodCalendar}.php`, `Steps/MigratePeriods.php` | Langkah `periode` |
| `app/LegacyMigration/Submissions/{V1Status,SubmissionAnswers,EvaluatedSubmissions}.php`, `Files/DocumentRule.php`, `Steps/MigrateSubmissions.php` | Langkah `pengajuan` |
| `app/LegacyMigration/Steps/{MigrateResearchMembers,MigrateStudentMembers}.php` | Langkah `anggota`, `mahasiswa` |
| `app/LegacyMigration/Steps/{MigratePartners,MigrateBudgetLines,MigrateTargetOutputs}.php` | Langkah `mitra`, `rab`, `target-luaran` |
| `app/LegacyMigration/Submissions/MigratedSubmissions.php` | Peta v1 `submissions.id` → v2 id + `submitted_by` profil, dipakai lima langkah anak |
| `app/LegacyMigration/StepRegistry.php`, `app/Providers/AppServiceProvider.php` (ubah) | Urutan langkah; bind `PeriodDates` |
| `tests/Feature/LegacyMigration/...` | Test per task + `SubmissionMigrationTest` ujung ke ujung |
| `docker/legacy-migration/README.md`, roadmap, catatan terpusat, `keputusan-pemilik.md` (ubah) | Dokumentasi |

---

### Task 1: `legacy_id` dan pengecualian BR-SM-01

**Files:**
- Create: `database/migrations/2026_11_28_120000_add_legacy_id_to_form_submissions.php`
- Modify: `app/Models/FormSubmission.php` (docblock), `app/Actions/FormSubmission/SubmitFormSubmission.php:148-152` (komentar), `app/LegacyMigration/Profile/Checks/ActiveSubmissionConflicts.php`, `app/LegacyMigration/Report/FindingCode.php`
- Test: `tests/Feature/LegacyMigration/LegacyIdIndexTest.php`, `tests/Feature/Submission/SubmitUniquenessTest.php`, `tests/Feature/LegacyMigration/Profile/ActiveSubmissionConflictsTest.php`

**Interfaces:**
- Produces: kolom `form_submissions.legacy_id bigint null unique`; index `one_active_submission_per_period_scheme` dengan predikat lama + `AND legacy_id IS NULL`; `FindingCode::DuplicateRow = 'duplicate_row'`, label `'Baris ganda, digabung'`.

- [ ] **Step 1: Tulis test yang gagal**

```php
// LegacyIdIndexTest. Helper lokal twoActiveSubmissions(array $legacyIds, string $schemes = 'same'): array{int, int}
// membuat dua pengajuan approved, is_submitted, satu peneliti dan satu periode, lewat factory yang ada,
// lalu mengisi legacy_id lewat DB::table; mengembalikan kedua id.
it('lets migrated active submissions share researcher, period, and scheme', function () {
    [$a, $b] = twoActiveSubmissions(legacyIds: [1016, 1017]);
    expect(FormSubmission::whereIn('id', [$a, $b])->count())->toBe(2);
});
it('still refuses two new active submissions for the same researcher, period, and scheme', function () {
    expect(fn () => twoActiveSubmissions(legacyIds: [null, null]))->toThrow(UniqueConstraintViolationException::class);
});
it('keeps legacy ids unique', function () {
    expect(fn () => twoActiveSubmissions(legacyIds: [7, 7], schemes: 'different'))->toThrow(UniqueConstraintViolationException::class);
});

// SubmitUniquenessTest — pola test BR-SM-01 yang sudah ada di berkas itu.
it('[BR-SM-01] blocks a new submission when the researcher has a migrated active one', function () {
    // pengajuan approved dengan legacy_id di periode + skema yang sama, lalu SubmitFormSubmission pada draft baru
    // expect ValidationException dengan pesan activeSubmissionRejection yang sudah ada
});

// ActiveSubmissionConflictsTest
it('does not group submissions without a period or scheme', function () {
    // dua pengajuan profil sama, terkirim, scheme_id null → tanpa temuan active_submission_conflict
});
```

- [ ] **Step 2: Jalankan, pastikan gagal** — `$PEST tests/Feature/LegacyMigration/LegacyIdIndexTest.php`: kolom `legacy_id` tidak ada.
- [ ] **Step 3: Implementasi.** Migration: `addColumn` + `unique`, `DROP INDEX` lalu `CREATE UNIQUE INDEX` dengan predikat persis seperti `2026_08_17_000003` ditambah `AND legacy_id IS NULL`; `down()` mengembalikan index lama lalu membuang kolom. Komentar di migration menyebut ADR 0020 butir 4. Komentar `activeSubmissionClash()`: "Cermin predikat index **kecuali** `legacy_id`: baris v1 tetap menghalangi pengajuan baru (ADR 0020 butir 4); index hanya membebaskan baris v1 satu sama lain." Kode PHP-nya tidak berubah. `ActiveSubmissionConflicts`: lewati baris yang periode atau skemanya NULL (semantik index PostgreSQL). Tambah `DuplicateRow`.
- [ ] **Step 4: Jalankan test di atas** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(legacy): legacy_id dan pengecualian BR-SM-01"`

---

### Task 2: Turunan struktur Form v1 dari data

**Files:**
- Create: `app/LegacyMigration/FormsV1/{MonevPercent,FileTypeField,TypeUsage,V1Blueprint}.php`
- Test: `tests/Feature/LegacyMigration/FormsV1/V1BlueprintTest.php`, `tests/Unit/LegacyMigration/MonevPercentTest.php`

**Interfaces:**
- Produces:
  - `MonevPercent::of(string $name): ?int`: `70`, `100`, atau `null`. Regex `/(?<!\d)(70|100)(?!\d)/`.
  - `final readonly class FileTypeField { public function __construct(public int $fileTypeId, public string $label, public bool $isUrl, public ?int $percent) {} }` (label = `trim(file_types.nama)`, `isUrl` = format `file_type_formats.nama` = `url`, tanpa beda huruf).
  - `TypeUsage::read(MigrationContext $context, string $step): array<int, TypeUsage>` (kunci = id `submission_types` v1, **semua** jenis v1 termasuk yang tanpa pengajuan); properti `public array $percents` (`list<int>` unik terurut, dari `submission_monevs`→`monevs` dan dari file tambahan berpersen) dan `public array $fileTypes` (`list<FileTypeField>` terurut id, hanya file type yang punya baris `submission_additional_files` untuk jenis itu). Nama `monevs` tanpa persen → `Finding($step, InvalidValue, 'monevs', id, 'nama monev tanpa 70/100')`, diabaikan.
  - `V1Blueprint::from(TypeUsage $usage): self`; `cycles(): array<int, list<FileTypeField>>` (kunci siklus 1..n, keputusan builder 1–2); `cycleCount(): int`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('reads the percent from v1 monev and file type names', function (string $name, ?int $percent) {
    expect(MonevPercent::of($name))->toBe($percent);
})->with([
    ['Monev70PengmasBatch12025', 70], ['Monev 100 Penelitian Berbasis Luaran 2026', 100],
    ['Bukti Pengeluaran Penelitian (70%)', 70], ['Slide Presentasi Monev 100% PDF', 100],
    ['Surat Pernyataan Luaran', null], ['Monev 2025', null],
]);

it('numbers cycles by the percents a type actually uses', function () {
    // jenis 1: file 70% + 100% → cycles [1 => [70%...], 2 => [100%..., tanpa persen...]]
    // jenis 4: hanya monev 100 → cycles [1 => [100%..., tanpa persen...]]
    // jenis 3: tanpa monev dan file → cycles []
});
it('puts a type with only unnumbered files in one monev cycle', function () { /* cycleCount() === 1 */ });
it('marks URL file types', function () { /* format "url" → isUrl true */ });
it('reports a monev name without a percent and ignores it', function () { /* ids(InvalidValue) === [id] */ });
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** `TypeUsage::read` hanya membaca: `submission_types`, `file_types`, `file_type_formats`, `monevs`, dan dua kueri berkelompok (`submission_monevs` ⋈ `submissions`, `submission_additional_files` ⋈ `submissions`) per `submission_type_id`. Pengarsipan `file_types`, `file_type_formats`, `monevs` milik langkah `form-v1` (Task 3); MIG-4 tidak mengarsipnya lagi.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): turunan struktur Form v1`

---

### Task 3: Langkah `form-v1`

**Files:**
- Create: `app/LegacyMigration/FormsV1/{SubmissionFormV1,FormWriter,PhaseWriter,FormV1,FormV1Structure}.php`, `app/LegacyMigration/Steps/MigrateFormsV1.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateFormsV1Test.php`

**Interfaces:**
- Consumes: `TypeUsage::read()`, `V1Blueprint` (Task 2); `MissingReferenceData` (MIG-2) bila tipe Form/field/fase atau organisasi institusi belum di-seed.
- Produces:
  - `SubmissionFormV1::FIELDS`: `array<string, array{type: string, label: string, required: bool}>`, kunci tetap urut: `judul` (`submission_title`, "Judul", wajib), `abstrak` (`textarea`), `kata_kunci` (`text`), `judul_en` ("Judul (Bahasa Inggris)"), `abstrak_en`, `kata_kunci_en`, `skema` (`scheme_selector`, "Skema", wajib), `tkt` (`text`, "Kategori TKT (v1)"), `fokus` (`text`, "Fokus Riset"), `telepon` (`phone`, "Nomor Telepon"), `total_dana` (`number`, "Total Dana Diajukan"), `dana_pribadi` (`number`), `dana_lain` (`number`), `proposal` (`file`, "Berkas Proposal").
  - `final readonly class FormV1 { int $formId; int $phaseId; int $versionId; int $submitStepId; int $outputStepId; array $fieldIds /* array<string,int> kunci FIELDS */; array $monev /* array<int, array{step: int, form: int, fields: array<int,int> fileTypeId => fieldId}> */; array $labels /* list<array{form_field_id:int, type:string, label:string, options:list<never>}>, bentuk FieldLabelSnapshot (BR-FE-35) tanpa field pemilih kolom */ }`.
  - `FormV1Structure::forType(int $v1SubmissionTypeId): FormV1` (baca dari database v2 lewat `IdMap` `('submission_types', id, 'forms')` dan `('submission_types', id, 'form_phases')`; field monev dicocokkan dengan label = nama file type), Dipakai Task 5, 6 dan MIG-4.
  - IdMap: `('submission_types', id, 'forms')` (Form pengajuan), `('submission_types', id, 'form_phases')`.
  - Judul: Form pengajuan `"Pengajuan {jenis} (v1)"`, Form monev `"Laporan Monev {romawi} {jenis} (v1)"` (`DeadlineType::cycleName()` tanpa awalan "Monev "), satu Form bersama `"Unggah Luaran (v1)"` dengan field `textarea` "Keterangan Luaran" opsional, tahap `"Tahap {jenis} (v1)"`. Deskripsi: `"Dibangkitkan dari SIMPAS v1 untuk data hasil migrasi."`. Tipe Form: `Pengajuan` / `Monitoring Evaluasi Pengajuan`; tipe fase: `Pengajuan` untuk langkah pertama, `Evaluasi Pengajuan` untuk lainnya (pola `QaCatalog::phase()`).

- [ ] **Step 1: Tulis test yang gagal**

```php
beforeEach(fn () => $this->seed(ReferenceDataSeeder::class)); // + fixture v1 dua jenis, monev 70/100, file 70%, 100%, tanpa persen, URL

it('builds a published, pinned-ready phase per v1 submission type', function () {
    // per jenis: forms aktif + published_at = jangkar; form_phases aktif; satu form_phase_versions number 1;
    // langkah: [submit null needs_review true, submit 1 true, submit 2 true, output null false], order 1..4
});
it('anchors every v1 form at the oldest v1 submission', function () {
    // forms/form_fields created_at dan required_since (wajib) = created_at pengajuan tertua (UTC→Makassar)
});
it('[BR-FE-11] keeps the title required for the oldest v1 submission', function () {
    // FormField judul ->isRequiredFor(FormSubmission dengan created_at = jangkar) === true
});
it('puts URL file types in url fields and the rest in file fields', function () {});
it('grants every v1 form to the institution for submissions.create', function () {});
it('shares one output form across phases', function () { /* Form "Unggah Luaran (v1)" sole */ });
it('resolves the structure back for later steps', function () {
    // FormV1Structure::forType(1)->monev[2]['fields'][$fileType100Id] adalah field berlabel nama file type itu
});
it('stops naming the missing reference type when the seeder has not run', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Jangkar = `min(submissions.created_at)` v1 (`utcDateTime`), atau waktu mulai langkah bila tidak ada pengajuan. `FormWriter::form(string $title, string $type, list<array{type,label,required}> $fields, CarbonImmutable $at): array{form: int, access: int, fields: list<int>}`. `PhaseWriter::phase(string $title, list<array{access:int, phaseType:string, review:bool, kind:DeadlineType, cycle:?int}> $steps, CarbonImmutable $at): array{phase:int, version:int, steps:list<int>}`. `published_by` kosong. Arsip `file_types`, `file_type_formats`, `monevs`. `RowCount('form-v1', 'submission_types', n, 'form_phases', n)`.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah form-v1`

---

### Task 4: Berkas tanggal monev pemilik

**Files:**
- Create: `app/LegacyMigration/PeriodDates.php`, `app/LegacyMigration/Exceptions/MissingPeriodDates.php`, `database/legacy/period_dates.php`
- Modify: `app/Providers/AppServiceProvider.php` (bind seperti `SchemeLimits`)
- Test: `tests/Feature/LegacyMigration/PeriodDatesTest.php`

**Interfaces:**
- Produces:
  - Bentuk berkas (kunci = id periode v1; nilai `'YYYY-MM-DD HH:MM'` jam dinding Makassar atau `null`):
    ```php
    25 => [ // 2026 - All Skema PPM
        'evaluation' => null, 'revision' => null, 'output' => null,
        'monev' => [1 => ['submit' => null, 'evaluation' => null], 2 => ['submit' => null, 'evaluation' => null]],
    ],
    ```
  - `PeriodDates::fromFile(string $path): self`, `PeriodDates::of(array $entries): self`.
  - `PeriodDates::missing(int $periodId, int $cycles): list<string>`: kunci yang belum diisi (`'evaluation'`, `'monev.1.submit'`, ...); seluruh kunci bila periode tidak ada.
  - `PeriodDates::dates(int $periodId, int $cycles): list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>` (tanpa Batas Pengiriman; dipanggil hanya bila `missing() === []`).
  - `MissingPeriodDates::for(array<int, list<string>> $missing)`: pesan `"Tanggal monev periode aktif belum diisi di database/legacy/period_dates.php: #25 (evaluation, monev.1.submit), ..."`.
  - Kesalahan bentuk → `InvalidRule::at('submission_periods', $id, $key, 'harus "YYYY-MM-DD HH:MM"')`; kunci tak dikenal dan siklus di luar 1..10 juga `InvalidRule`.
  - Berkas awal: enam periode aktif dari dump (#24, #25, #27, #28, #29, #32), komentar nama periode + Batas Pengiriman, kunci `monev` sesuai siklus tahap tertautnya (#29: tanpa `monev`), semua `null`.

- [ ] **Step 1: Tulis test yang gagal** — `missing()` untuk periode tak tercatat, sebagian terisi, terisi penuh; `dates()` mengubah `'2026-12-10 23:59'` menjadi `CarbonImmutable` zona aplikasi bernilai jam itu; format salah dan kunci tak dikenal melempar `InvalidRule`; berkas di repo bisa dimuat (`PeriodDates::fromFile(database_path('legacy/period_dates.php'))`).
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi** mengikuti pola `SchemeLimits` dan `RuleValue`.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): berkas tanggal monev periode aktif`

---

### Task 5: Langkah `periode`

**Files:**
- Create: `app/LegacyMigration/Periods/{LinkedTypes,PeriodCalendar}.php`, `app/LegacyMigration/Steps/MigratePeriods.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigratePeriodsTest.php`

**Interfaces:**
- Consumes: `FormV1Structure::forType()` (Task 3), `PeriodDates` (Task 4, di-inject konstruktor).
- Produces:
  - `LinkedTypes::read(MigrationContext $context): array<int, list<int>>`: id periode v1 → id jenis v1 (jenis skema kategori periode ∪ `submission_type_id` pengajuan di periode itu, unik terurut).
  - `PeriodCalendar::closed(CarbonImmutable $close, CarbonImmutable $lastProgress, int $cycles): list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>`: submit null = `close`; evaluation null, revision null, output, dan per siklus submit + evaluation = `max(close, lastProgress)`.
  - IdMap `('submission_periods', id, 'submission_periods')`. Tulis `submission_periods`, `submission_dates`, `submission_period_phases`, `phase_version_pins` (keputusan builder 6–7).
  - Arsip `submission_periods`, `submission_categories`, `submission_category_statuses`, `scheme_submission_categories`. `RowCount('periode', 'submission_periods', n, 'submission_periods', m)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('closes every step of a past period at its last progress time', function () {
    // travelTo 2026-11-28 10:00 Makassar; periode lalu → submission_dates: submit null = close_time,
    // sisanya = last_progress_time, jam dinding sama dengan v1
});
it('reads active period dates from the owner file', function () {});
it('stops listing every active period without owner dates', function () {
    // dua periode aktif tanpa entri → MissingPeriodDates menyebut keduanya, tidak ada baris periode tertulis
});
it('treats a period ending at 23:59 Makassar today as active', function (string $utcNow) {
    // last_progress_time '2026-11-28 23:59:00'; travelTo($utcNow, 'UTC') → butuh berkas tanggal
})->with(['2026-11-28 15:58:00']);
it('treats a period that ended at 23:59 Makassar as closed one minute later', function () {
    // travelTo('2026-11-28 16:00:00 UTC') → tanpa berkas tanggal, tertutup
});
it('links the phases of its scheme types and of its submissions', function () {
    // kategori berisi skema jenis 2; pengajuan jenis 1 di periode itu → dua submission_period_phases
});
it('pins every linked phase to version 1 at the opening time', function () {});
it('suffixes duplicate period names and reports them', function () {
    // "2025 - Batch 1" (#16, #18) → "2025 - Batch 1 (v1 #16)" dan "(v1 #18)", ids(DerivedValue) === [16, 18]
});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Jumlah siklus per periode = `max(cycleCount)` tahap tertautnya (`count(FormV1Structure::forType($t)->monev)`). Semua periode diperiksa dulu, lalu `MissingPeriodDates` dilempar sekali dengan daftar lengkap (pola `MigrateSchemeCatalog`). Aktif = `localDateTime('last_progress_time')->isFuture()`.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah periode`

---

### Task 6: Langkah `pengajuan`

**Files:**
- Create: `app/LegacyMigration/Submissions/{V1Status,EvaluatedSubmissions,SubmissionAnswers,MigratedSubmissions}.php`, `app/LegacyMigration/Files/DocumentRule.php`, `app/LegacyMigration/Steps/MigrateSubmissions.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateSubmissionsTest.php`, `tests/Feature/LegacyMigration/Files/DocumentRuleTest.php`, `tests/Unit/LegacyMigration/V1StatusTest.php`

**Interfaces:**
- Consumes: `FormV1Structure` (Task 3), IdMap `submission_periods` (Task 5), `schemes` dan `user_profiles` (MIG-2), `LegacyFiles::import()`.
- Produces:
  - `V1Status::of(?string $v1Status, bool $isSubmitted, bool $evaluated): ?array{status: string, is_submitted: bool, derived: bool}`: `null` = kombinasi tak dikenal (keputusan builder 8). Status = `Draft::$name`, `Submitted::$name`, ... (bukan string literal).
  - `EvaluatedSubmissions::ids(MigrationContext $context): array<int, true>`: id pengajuan v1 yang punya evaluasi.
  - `SubmissionAnswers::of(LegacyRow $submission, ?string $focus, ?string $trlCategory, ?string $proposalPath): array<string, string>`: kunci `SubmissionFormV1::FIELDS` → nilai; teks di-trim, kosong dibuang, `skema` tidak pernah ada (kolom), angka ditulis sebagai bilangan bulat tanpa pemisah, `0` dibuang untuk `dana_pribadi`/`dana_lain`.
  - `DocumentRule implements FileRule` (keputusan builder 12).
  - Baris `form_submissions`: `form_id`, `form_phase_detail_id` = `submitStepId` jenisnya, `submission_period_id`, `scheme_id`, `trl_id` null, `submitted_by` = `user_profiles.user_id` v2 dari profil pengusul, `status`, `is_submitted`, `last_completed_step` (7/6), `title` = judul di-trim, `legacy_id` = id v1, `submitted_field_labels` = `FormV1::labels` (JSON) bila terkirim, `created_at`/`updated_at` v1.
  - IdMap `('submissions', id, 'form_submissions')`. `MigratedSubmissions::load(MigrationContext $context): self` dengan `find(int $v1SubmissionId): ?int` dan `leaderProfile(int $v1SubmissionId): ?int` (id profil v1 pengusul), dibaca sekali per langkah anak.
  - Arsip `submissions`, `submission_statuses`, `research_focuses`. `RowCount('pengajuan', 'submissions', n, 'form_submissions', m)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('maps v1 status combinations', function (?string $v1, bool $sent, bool $evaluated, ?array $v2) {
    expect(V1Status::of($v1, $sent, $evaluated))->toBe($v2);
})->with([
    ['Menunggu Persetujuan', false, false, ['status' => 'draft', 'is_submitted' => false, 'derived' => false]],
    ['Menunggu Persetujuan', true, false, ['status' => 'submitted', 'is_submitted' => true, 'derived' => false]],
    ['Menunggu Persetujuan', true, true, ['status' => 'under_review', 'is_submitted' => true, 'derived' => false]],
    ['Sedang Direvisi', true, false, ['status' => 'needs_revision', 'is_submitted' => true, 'derived' => false]],
    ['Telah Direvisi', true, true, ['status' => 'resubmitted', 'is_submitted' => true, 'derived' => false]],
    ['Disetujui', false, false, ['status' => 'approved', 'is_submitted' => true, 'derived' => true]],
    ['Ditolak', true, true, ['status' => 'rejected', 'is_submitted' => true, 'derived' => false]],
    ['Sedang Direvisi', false, false, null],
    [null, true, false, null],
]);

it('writes the submission in its final v1 state on the v1 form', function () {
    // status, is_submitted, legacy_id, title, form_phase_detail_id = submitStepId, trl_id null, created_at v1
});
it('stores answers by field and keeps the scheme in its column', function () {
    // abstrak, kata_kunci_en, fokus "Smart City", tkt "Riset Dasar (TKT 1-3)", total_dana "75000000"
});
it('snapshots field labels for sent submissions only', function () {
    // submitted_field_labels == FieldLabelSnapshot::run($submission) untuk yang terkirim; null untuk draf
});
it('copies the proposal and stores its v2 path', function () {});
it('migrates the submission without a proposal when the file is missing or rejected', function (string $path) {
    // ids(MissingFile|RejectedFile) === [id]; tanpa form_field_responses proposal; pengajuan tetap ada
})->with(['private/proposal/1/x.php', 'private/../../.env', 'private/proposal/1/hilang.pdf']);
it('reports and skips an unknown status combination', function () {});
it('reports and skips a submission whose scheme or proposer was not migrated', function () {});
it('[BR-SM-01] keeps duplicate active v1 submissions', function () {
    // dua pengajuan Disetujui profil/periode/skema sama → keduanya masuk
});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Insert per 500 baris; jawaban `form_field_responses` per batch dengan `created_at`/`updated_at` pengajuan. Jawaban proposal hanya ditulis bila `LegacyFiles::import()` mengembalikan path.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah pengajuan`

---

### Task 7: Langkah `anggota` dan `mahasiswa`

**Files:**
- Create: `app/LegacyMigration/Steps/{MigrateResearchMembers,MigrateStudentMembers}.php`
- Test: `tests/Feature/LegacyMigration/Steps/{MigrateResearchMembersTest,MigrateStudentMembersTest}.php`

**Interfaces:**
- Consumes: `MigratedSubmissions` (Task 6), IdMap `user_profiles`, nama prodi v1 dari `study_programs` (sudah diarsip MIG-2, jangan diarsip ulang).
- Produces:
  - `research_members` (keputusan builder 9), `created_at`/`updated_at` v1. Arsip `submission_members`, `submission_member_statuses`. `RowCount('anggota', 'submission_members', n, 'research_members', m)` dan `RowCount('anggota', 'submission_members', k, 'form_submissions.submitted_by', k)` untuk baris pengusul.
  - `student_members`: `name` = `nama_mahasiswa` di-trim, `student_id` = `nim` di-trim, `study_program` = nama prodi v1. NIM ganda dalam satu pengajuan: id terkecil masuk, sisanya `DuplicateRow`. Arsip `submission_student_members` (memuat `judul_ta`). `RowCount('mahasiswa', ...)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('skips the proposer row and maps member statuses', function () {
    // Ketua (profil pengusul) → tidak ada baris; Disetujui/Anggota → active; Menunggu/Ditolak → inactive; role member
});
it('[BR-SM-07] gives no access to a member who has not accepted', function () {
    // FormSubmission::isAccessibleBy(user anggota inactive) === false; anggota active === true
});
it('merges duplicate members, keeping the active one', function () { /* ids(DuplicateRow) === [id baris kalah] */ });
it('reports members of submissions that were not migrated', function () { /* OrphanReference */ });
it('keeps the first student per NIM in a submission', function () {});
it('writes the v1 study program name for students', function () {});
```

- [ ] **Step 2–4:** gagal → implementasi → PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah anggota dan mahasiswa`

---

### Task 8: Langkah `mitra`, `rab`, `target-luaran`

**Files:**
- Create: `app/LegacyMigration/Steps/{MigratePartners,MigrateBudgetLines,MigrateTargetOutputs}.php`
- Test: `tests/Feature/LegacyMigration/Steps/{MigratePartnersTest,MigrateBudgetLinesTest,MigrateTargetOutputsTest}.php`

**Interfaces:**
- Consumes: `MigratedSubmissions` (Task 6), IdMap `('budget_plan_components', id, 'budget_components')` (MIG-2).
- Produces:
  - `submission_partners` (keputusan builder 10); `nama_mitra` kosong → `InvalidValue` "nama_mitra kosong", dilewati. Arsip `submission_partners`.
  - `budget_line_items`: `item_name` = `item`, `unit` = `satuan`, `volume`, `unit_price` = `harga_satuan`, `total` apa adanya; `total` ≠ volume × harga → `InvalidValue` "total tidak sama dengan volume x harga" tetapi baris tetap masuk. Arsip `submission_budget_plans`, `budget_plan_outers`, `budget_plan_outer_types` (0 baris saat ini; baris yang ada dilaporkan `InvalidValue` "lampiran RAB v1 belum dipetakan").
  - `submission_target_outputs` (keputusan builder 11). Arsip `submission_outers`, `submission_outer_types`.
  - Satu `RowCount` per pasangan tabel.

- [ ] **Step 1: Tulis test yang gagal** — deskripsi mitra hanya berisi baris yang terisi; mitra tanpa nama dilaporkan; RAB volume 0 masuk apa adanya; komponen yang tidak terpetakan → `OrphanReference`; tiap nama jenis luaran v1 → kode yang benar dan `description` = nama v1 (dataset tujuh nama); nama tak dikenal dilaporkan.
- [ ] **Step 2–4:** gagal → implementasi → PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah mitra, RAB, dan target luaran`

---

### Task 9: Rangkaian ujung ke ujung, dokumentasi, latihan

**Files:**
- Modify: `app/LegacyMigration/StepRegistry.php`, `tests/Feature/LegacyMigration/StepRegistryTest.php`, `docker/legacy-migration/README.md`, `docs/plans/2026-11-23-migrasi-v1-roadmap.md`, `docs/plans/2026-11-11-fase-reuse-catatan-bug.md` (B29 g → Selesai), `docs/plans/keputusan-pemilik.md` (P9, P10)
- Test: `tests/Feature/LegacyMigration/SubmissionMigrationTest.php`

**Interfaces:**
- Produces: urutan `organisasi, komponen-rab, skema, pengguna, profil, reviewer, form-v1, periode, pengajuan, anggota, mahasiswa, mitra, rab, target-luaran`.

- [ ] **Step 1: Tulis test ujung ke ujung yang gagal** (fixture kecil semua tabel di atas, `legacy:migrate` lewat perintah, storage sementara berisi satu proposal)

```php
it('shows a migrated submission that needs revision to its proposer with all answers and the proposal', function () {
    // login sebagai pengusul v1 → halaman detail pengajuan 200; ReadableSubmissionAnswers memuat semua isian;
    // unduh proposal lewat route user.submissions.files.show → 200 dengan isi file fixture
});
it('lets an active member read the submission and keeps an invited member out', function () {});
it('[BR-FE-11] reads every answer of the oldest v1 submission', function () {});
it('archives every source table at most once', function () {
    // legacy_records tanpa pasangan (source_table, source_id) ganda — unique index sudah menjaga; test memastikan run sukses
});
it('counts rows for every MIG-3 step in the report', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal** (langkah belum terdaftar).
- [ ] **Step 3: Daftarkan langkah** di `StepRegistry` (urutan di atas) dan perbarui `StepRegistryTest`.
- [ ] **Step 4: Gate penuh**, satu per satu dengan watchdog: `composer run quality` di container (`env COMPOSER_PROCESS_TIMEOUT=0`), `npm run quality`. Baca hasilnya; kegagalan dilaporkan apa adanya.
- [ ] **Step 5: Latihan dengan dump asli** (runner migrasi, database kosong `simpas_migrasi`, salinan storage kosong atau milik pemilik): isi sementara `schemes.php`, `rules.php` (P2), dan `period_dates.php` **tanpa di-commit**, jalankan `legacy:migrate`, catat durasi, hitungan per langkah, dan jumlah temuan per kode. Pastikan hitungan cocok dengan "Fakta dari dump". Kembalikan berkas sementara (`git checkout -- database/legacy`).
- [ ] **Step 6: Dokumentasi.** README: bagian MIG-3 (langkah, berkas tanggal, keputusan builder 1–12). Roadmap: MIG-3 **selesai** + tanggal latihan. Catatan terpusat: B29 g ke Selesai (commit Task 1). `keputusan-pemilik.md`: P9 (berkas tanggal monev, batas sebelum latihan resmi), P10 (keputusan builder MIG-3, sebelum hari pindah).
- [ ] **Step 7: Commit** — `feat(legacy): rangkaian MIG-3 dan latihan`
