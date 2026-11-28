# MIG-5 Luaran, Pengumuman, Audit, Pemeriksaan, Hari Pindah: Rencana Implementasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `legacy:migrate` memindahkan luaran, pengumuman, dan riwayat aktivitas v1; perintah baru `legacy:verify` merekonsiliasi hasil dengan v1 dan menjalankan pemeriksa invarian (gagal = kode keluar 1); skrip latihan staging dan runbook hari pindah membuat seluruh prosedur bisa diulang dan diukur durasinya.

**Architecture:** Tiga `Step` baru (`luaran`, `pengumuman`, `aktivitas`) ditulis seperti langkah MIG-2..4 (`DB::table()`, ADR 0020). Luaran memakai satu pemeta per tabel v1 (`app/LegacyMigration/Outputs/`). `LegacyFiles` mendapat disk target yang bisa dipilih, karena lampiran pengumuman v2 hidup di disk `public`. Pemeriksaan sesudah migrasi hidup di `app/LegacyMigration/Verify/`: rekonsiliasi membaca v1, v2, dan JSON laporan `legacy:migrate`; invarian memakai aturan v2 yang sudah ada (`RequiredFieldGuard`, `ResearchOutputMetadata`, `AnnouncementHtml`, `FormSubmission::isAccessibleBy`). Hasilnya `MigrationReport` biasa (jenis `verify`), jadi `ReportStore` dan Markdown-nya dipakai ulang.

**Tech Stack:** Laravel 13, PHP 8.4, PostgreSQL (target), MariaDB 10.11 (sumber), SQLite (fixture test), Pest, bash (skrip staging).

**Spec:** [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) §2, §6.2 langkah 8–12, §6.5, §6.6, §6.7, §6.8, §6.9 · [ADR 0020](../adr/0020-migrasi-v1-menulis-keadaan-akhir.md) · DDD [`supporting/03_research_output.md`](../requirement-analysis/ddd/supporting/03_research_output.md) · Peta: [`2026-11-23-migrasi-v1-roadmap.md`](2026-11-23-migrasi-v1-roadmap.md) · Rencana sebelumnya: [`2026-11-28-mig4-review-monev.md`](2026-11-28-mig4-review-monev.md) · Staging: [`docs/qa/staging.md`](../qa/staging.md)

## Fakta dari dump (2026-11-29, hanya hitungan)

| Hal | Temuan | Akibat di rencana |
| --- | --- | --- |
| Luaran v1 | `articles` 384, `publication_histories` 296, `intellectual_properties` 157 (+169 file), `meeting_histories` 139, `prototypes` 88 (+69 file), `books` 10, `pks` 5. Semua menempel pada pengajuan Disetujui; tidak ada yatim | 1.079 `research_outputs`; BR-RO-01 terpenuhi. |
| Padanan tipe | Sama dengan `MigrateTargetOutputs::CODES`: Publikasi Ilmiah dan Artikel LPPM → `article`, Pertemuan Ilmiah → `meeting`, HAKI → `ip`, Prototype → `prototype`, Buku → `book`, PKS → `pks` | Satu pemeta per tabel. |
| Isian wajib v2 tanpa sumber | Artikel LPPM tanpa `journal_name`/`journal_type`; buku tanpa `publisher`; `meeting_types` v1 berisi "Jurnal Internasional/Nasional", tidak cocok dengan seminar/konferensi/lokakarya | Dibiarkan kosong, tidak dikarang; pemeriksa invarian mencatatnya sebagai pengecualian diterima. |
| Nilai kotor | `tahun` bukan 4 digit: 14 publikasi ("2024 (submitted)", "Belum terbit", "-", "2024/2025"), 2 pertemuan kosong; URL bukan http(s): 44 publikasi, 3 artikel | Tahun = tahun 4 digit pertama; selain itu kosong + `invalid_value`. URL tidak sah kosong + `invalid_value`. |
| Jenis HKI | Dipakai: Hak Cipta 147, Paten Sederhana 7, Paten (Biasa) 2, Desain Industri 1; empat jenis lain tidak dipakai | Semuanya berpadanan; jenis tak berpadanan tetap aman (kosong + `invalid_value`). |
| Jenis prototipe | Prototype 58, Produk Inovasi 28, Produk Industri 2; tidak ada padanan di hardware/software/other | `other`; nama v1 di arsip. |
| File luaran | 24 prototipe tanpa file; `created_at` kosong pada 58 HKI (file-nya bertanggal) | BR-RO-04 pengecualian diterima; tanggal dari file tertua. |
| PKS | 5, **semuanya pada pengajuan Penelitian**; `ResearchOutputGuard` membandingkan nama jenis dengan `'CommunityService'` yang tidak pernah ada di data nyata (seeder QA: "Pengabdian kepada Masyarakat") | Dipindah apa adanya; bug v2 dicatat B32. |
| Pengumuman | `posts` 13 (semua Aktif, isi HTML berisi `p br strong h2 ol li a` saja), `post_files` 15 (semua Aktif, pdf/docx), 1 post tanpa file. v1 menampilkan post Aktif yang punya file Aktif di landing page untuk tamu | `type = public`; lampiran ke disk `public` karena layar v2 membaca `Storage::disk('public')->url()`. |
| Log aktivitas | 190.395 baris: GET 156.283, HEAD 1, POST 25.526, PUT 6.744, DELETE 1.828, PATCH 13. Semua URL absolut, 14.133 ber-query string; tidak ada user yatim; 2025-02-22 s.d. 2026-09-26 | Hanya method pengubah keadaan (34.111) yang dipindah (keputusan builder 1). |
| Tabel belum tersentuh | Sesudah MIG-4 hanya tabel di atas, tabel jenisnya, dan tiga tabel kosong (`access_rights`, `access_right_roles`, `educational_backgrounds`) | Rekonsiliasi cakupan tabel (Task 6). |
| Pembaca audit v2 | Semua lewat `AuditEntry::auditOnly()` (`log_name = 'audit'`); opsi filter Aksi = `distinct description`; `RecentActivity` = 5 terbaru | Deskripsi tetap per method, bukan URL. |

## Prasyarat pemilik

Ditambahkan ke [`keputusan-pemilik.md`](keputusan-pemilik.md) di Task 9, tidak menghalangi kerja:

1. **P12 Keputusan builder MIG-5** (daftar di bawah), boleh dibalik. Butir 1 menyimpang dari desain §6.2 butir 10 dan disebut paling atas.
2. **P13 Latihan resmi di staging**: menjalankan `scripts/staging/migrate-v1.sh` dengan dump terbaru dan salinan storage (P4), lalu menulis durasinya. Termasuk persetujuan menaruh data asli di staging (di balik Basic Auth, `MAIL_MAILER=log`) atau memilih mesin privat lain (desain §6.9).
3. **P14 Hari pindah**: tanggal, pengumuman ke pengguna, siapa mengambil dump dan rsync di server v1, alamat v1 read-only, dan apakah server produksi memakai tata letak compose yang sama dengan staging.

## Keputusan builder (dicatat di README dan P12; pemilik boleh membalik)

1. **Log aktivitas: hanya POST, PUT, PATCH, DELETE yang dipindah** (34.111 baris). Desain §6.2 butir 10 menyebut semua baris. GET dan HEAD (156.284) adalah kunjungan halaman, jenis kejadian yang tidak pernah dicatat log audit v2. Memindahkannya membanjiri Log Audit dan Aktivitas Terbaru operator. Keduanya dilaporkan sebagai satu temuan ringkasan `not_migrated`. Pembalikannya cukup mengubah satu konstanta.
2. Entri log v1: `log_name = 'audit'`, deskripsi `"Aktivitas SIMPAS v1 ({METHOD})"`, tanpa subjek, `causer` = pengguna v2, `properties = {legacy_id, method, path}`. `path` adalah URL tanpa skema, host, dan query string. IP, user agent, status respons, `request_payload`, dan `response_body` tidak dibaca (desain §6.6). Tabel ini **tidak** diarsip ke `legacy_records`, karena isinya sudah tersimpan di `activity_log`.
3. **Luaran per tabel** (kunci metadata v2 ← kolom v1; kolom lain hanya diarsip):
   - `publication_histories` → `article`: `title`←`judul`, `journal_name`←`nama_jurnal`, `journal_type`←`journal_type_id` (Internasional → `international`, Nasional → `national`), `year`←`tahun`, `url`←`url`, `doi` kosong; file `file_path_bukti`.
   - `articles` → `article`: `title`←`judul`, `url`←`url`, `year`←tahun dari `tanggal`; `journal_name`, `journal_type` kosong.
   - `meeting_histories` → `meeting`: `title`←`judul`, `year`←`tahun`, `description`←`abstrak`, `meeting_type` kosong; file `file_path_bukti`.
   - `books` → `book`: `title`←`judul_buku`, `year`←tahun dari `tanggal`, `publisher` dan `isbn` kosong; file `file_path`.
   - `pks` → `pks`: `title`←`judul_pks`, `involved_parties`←`pihak_terlibat`, `start_date`←`tanggal_mulai`, `end_date`←`tanggal_selesai`, `description`←`deskripsi`; file `file_path`.
   - `intellectual_properties` → `ip`: `title`←`judul_penelitian`, `ip_type` (Hak Cipta → `copyright`, Paten Sederhana → `simple_patent`, Paten (Biasa) → `patent`, Desain Industri → `industrial_design`, Merk → `trademark`), `registration_date`←`tanggal`, `registration_number` dan `status` kosong; file dari `intellectual_property_files`.
   - `prototypes` → `prototype`: `name`←`judul_penelitian`, `prototype_type = other`, `description`←`deskripsi`; file dari `prototype_files`.
4. **Nilai tidak ditebak.** Tahun = tahun 4 digit pertama (1900 s.d. 2099) di teks; teks tanpa tahun menjadi kosong + `invalid_value`. Tahun yang diambil dari teks lebih panjang dilaporkan `derived_value`. URL bukan `http(s)://` dan tanggal yang tidak berbentuk `Y-m-d` menjadi kosong + `invalid_value`. Isian wajib yang tidak punya kolom sumber dibiarkan kosong.
5. Luaran: `created_by` = pengusul pengajuan v2 (`submitted_by`). `created_at` HKI yang kosong = `created_at` file HKI tertua, selain itu `updated_at` pengajuan v2 (`derived_value`).
6. File luaran: `original_name = "Bukti {label} {n}.{ext}"` (label: Artikel, Seminar, Buku, PKS, HKI, Prototipe; n mulai 1 per luaran), `size` dari salinan. File yang tidak tersalin tidak membuat baris `research_output_files`.
7. **Pengumuman:** `type = public`, `created_by` = pengguna v2 penulis post, `title` lewat `ColumnText::fit()`, `content` = `AnnouncementHtml::sanitize(isi)`, tanpa target peran. Post yang di v1 tidak tampil (status Tidak Aktif atau tanpa file Aktif) mendapat `expired_at` = `updated_at` (`derived_value`), sehingga tersembunyi dari pembaca tetapi tetap ada di layar kelola.
8. Lampiran pengumuman: hanya `post_files` Aktif (yang lain `inactive_row`). Disalin ke disk `public` di bawah `announcements/legacy/`, `file_name = "Lampiran {n}.{ext}"`, `mime_type` dari disk, `file_size` dari salinan. `legacy_files.target_disk` mencatat disknya.
9. **Pemeriksa invarian:** pelanggaran membuat `legacy:verify` keluar 1. Pengecualian yang diterima tetap dilaporkan per id: ADR 0020 butir 3 (diputus tanpa reviewer), BR-SM-01 v1 (desain §5 butir 7), isian file wajib yang filenya tidak tersalin, isian wajib luaran tanpa sumber v1, BR-RO-04 tanpa file v1, PKS pada Penelitian (B32), pengusul nonaktif pada pengajuan yang sudah diputus.
10. Contoh uji pemilik (desain §6.7): satu pengajuan induk per (jenis v1, status v2) ber-`legacy_id` terkecil, ditambah satu pengajuan yang punya luaran, Monev II, dan catatan revisi. Paling banyak 25, hanya id.

## Global Constraints

- Semua constraint MIG-1 s.d. MIG-4 tetap berlaku: sumber hanya dibaca; logika di `app/LegacyMigration/`; tanpa `@phpstan-ignore`, baseline, `assert()`, inline `@var`, cast pembungkam; tanpa cabang `app()->environment('testing')`; **tanpa data pribadi** di repo, laporan, log, pesan exception (hanya tabel, kolom, id, kode, hitungan); dump dan storage v1 tidak pernah di-commit.
- ADR 0020 butir 2: langkah **tidak pernah** memanggil Action, `event()`, Notification, atau `Model::create()`. Tulis lewat `DB::table()`. Kelas `Support` murni (`AnnouncementHtml::sanitize`) boleh. `legacy:verify` hanya membaca: boleh memanggil `RequiredFieldGuard::missingFields`, `ResearchOutputMetadata::validated`, `FormSubmission::isAccessibleBy`, dan kueri `ChangesNoState`, tetapi tidak menulis ke v2 selain laporan di disk.
- Setiap langkah: hormati `RuleBook` (`RuleSkip::applies()` lalu `$context->rules->apply()`), satu `RowCount` per pasangan tabel, arsipkan **sekali** setiap tabel sumber yang dibacanya (`ArchivedRows::read` untuk tabel jenis), kecuali `user_activity_logs` (keputusan builder 2).
- Rujukan ke induk yang tidak dimigrasikan → `orphan_reference`, baris dilewati; pakai `IdMap::find()` atau `MigratedSubmissions::find()`, bukan `require()`.
- Waktu v1 UTC: `LegacyRow::utcDateTime()`. Kolom `date` v1 disimpan sebagai teks `Y-m-d` di metadata.
- Teks tampil ke pengguna (nama file, deskripsi audit) tanpa "—"; kolom berpanjang lewat `ColumnText::fit()`.
- Nama langkah: `luaran`, `pengumuman`, `aktivitas`. Nama perintah: `legacy:verify`.
- Ambang kualitas keras (`quality-budget.txt`): file PHP ≤ 200 baris, method ≤ 40 baris, kompleksitas ≤ 8, ≤ 4 parameter, ≤ 4 `return`, komentar prosa ≤ 3 baris. Pecah kelas pembantu di `app/LegacyMigration/{Outputs,Announcements,Verify}/`.
- Komentar business rule menyebut kodenya.
- Commit: subjek satu baris pendek, **tanpa** trailer `Co-Authored-By`.
- TDD wajib: setiap task menempelkan keluaran RED sebelum implementasi. Nama helper Pest global diberi awalan nama berkasnya.
- Worktree: `vendor/` disalin (`cp -a`), `.env` disalin, `node_modules` boleh symlink. Sebelum phpstan/pest: `free -m` ≥ 3 GB available, satu langkah berat sekali jalan, watchdog MemAvailable < 500 MB yang mematikan container.
- `$PEST` (dijalankan dari worktree):
  ```bash
  docker run --rm --network host --name mig5-pest -v /home/nas11ai/projects/valtech/sim-kerjasama-itk:/home/nas11ai/projects/valtech/sim-kerjasama-itk \
    -w "$PWD" -u "$(id -u):$(id -g)" -e DB_PORT=5433 \
    -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" -e APP_URL=http://localhost \
    simpas-ci:8.4 ./vendor/bin/pest
  ```
  Database test = database dev pemilik; setelah gate tawarkan `migrate:fresh --seed` + `db:seed --class=EndToEndFlowSeeder`.

## Review Focus

1. **Lampiran pengumuman v1 tidak bisa diunduh.** File yang hanya ada di disk privat membuat tautan di layar pengumuman 404. Dipaku di Task 4: URL dari `AnnouncementDetailData` menunjuk berkas yang ada di disk `public`.
2. **Log Audit tak terpakai.** URL sebagai deskripsi membuat ribuan opsi filter Aksi, dan query string membawa data isian. Dipaku di Task 5: `AuditLogList` hanya menawarkan deskripsi per method, `path` tanpa query string.
3. **Layar luaran galat pada luaran v1 yang isian wajibnya kosong.** Dipaku di Task 2: halaman detail luaran dan daftar luaran pengajuan tampil (200) untuk luaran `article` tanpa `journal_name`.
4. **`legacy:verify` lolos padahal ada baris hilang diam-diam.** Dipaku di Task 6: pasangan 1:1 dengan selisih yang tidak dijelaskan temuan menghasilkan `unexplained_difference` dan kode keluar 1.
5. **Skrip staging menyalakan scheduler di atas data asli sebelum go.** Dipaku di Task 8: skrip berakhir dengan aplikasi tetap `down` dan `queue`/`scheduler` tetap berhenti; uji bash memeriksa urutan perintahnya lewat `compose` palsu.

---

## File Structure

| File | Tanggung jawab |
| --- | --- |
| `database/migrations/2026_11_29_100000_add_target_disk_to_legacy_files.php`; `app/LegacyMigration/Files/{LegacyFiles,ImportedFile}.php`; `app/LegacyMigration/Report/FindingCode.php` | Disk target, hasil impor ber-ukuran, kode temuan baru |
| `app/LegacyMigration/Outputs/{OutputMapper,MappedOutput,OutputValues,OutputWriter,OutputFiles}.php`, `Outputs/Mappers/{Publication,Article,Meeting,Book,Pks}Mapper.php`, `Steps/MigrateResearchOutputs.php` | Langkah `luaran`, tabel berkolom file tunggal |
| `app/LegacyMigration/Outputs/Mappers/{IntellectualProperty,Prototype}Mapper.php`, `Outputs/ChildFiles.php` | HKI dan prototipe beserta tabel file anaknya |
| `app/LegacyMigration/Announcements/{PostVisibility,PostFiles}.php`, `Steps/MigrateAnnouncements.php` | Langkah `pengumuman` |
| `app/LegacyMigration/Activity/ActivityRow.php`, `Steps/MigrateActivityLogs.php` | Langkah `aktivitas` |
| `app/LegacyMigration/Verify/{Verifier,VerifyContext,MigrateReportJson,CountPairs}.php`, `Verify/Reconciliation/{RowCounts,FundsPerPeriod,StatusPerPeriod,FileManifest,TableCoverage}.php`, `app/Console/Commands/LegacyVerify.php` | `legacy:verify` dan rekonsiliasi |
| `app/LegacyMigration/Verify/Invariants/{Invariant,SubmissionInvariants,ReviewInvariants,AccessInvariants,OutputInvariants,IdentityInvariants,AnnouncementInvariants}.php`, `Verify/{FileGaps,OwnerSamples}.php` | Pemeriksa invarian dan contoh uji pemilik |
| `scripts/staging/migrate-v1.sh`, `tests/scripts/migrate-v1-test.sh`, `docs/runbook/hari-pindah-migrasi-v1.md` | Latihan staging dan runbook |
| `app/LegacyMigration/StepRegistry.php`, `docker/legacy-migration/README.md`, roadmap, catatan terpusat, `keputusan-pemilik.md` | Urutan langkah, dokumentasi |

---

### Task 1: Fondasi: disk target file, hasil impor, kode temuan

**Files:**
- Create: `database/migrations/2026_11_29_100000_add_target_disk_to_legacy_files.php`, `app/LegacyMigration/Files/ImportedFile.php`
- Modify: `app/LegacyMigration/Files/LegacyFiles.php`, `app/LegacyMigration/Report/FindingCode.php`
- Test: `tests/Feature/LegacyMigration/Files/LegacyFilesTest.php`, `tests/Feature/LegacyMigration/MigrationReportTest.php`

**Interfaces:**
- Produces:
  - Kolom `legacy_files.target_disk` `string(32)`, default `'local'`, tidak nullable.
  - `final readonly class ImportedFile { public function __construct(public string $path, public int $bytes, public string $extension) {} }` (`extension` huruf kecil, tanpa titik).
  - `LegacyFiles::importFile(string $step, LegacyRow $row, string $column, FileRule $rule): ?ImportedFile`; `import()` yang ada menjadi `return $this->importFile(...)?->path;` (pemanggil lama tidak berubah).
  - `LegacyFiles::onDisk(string $diskName, string $prefix): self`: salinan dengan akar sumber dan laporan yang sama, menulis ke `Storage::disk($diskName)` dengan awalan `$prefix` (mis. `'announcements/legacy/'`) sebagai ganti `'legacy/'`, dan mengisi `target_disk = $diskName`. Bawaan konstruktor: `PrivateUploadDisk::NAME`, `'legacy/'`.
  - `FindingCode::InactiveRow = 'inactive_row'` ("Baris nonaktif di v1, tidak dipindah"), `NotMigrated = 'not_migrated'` ("Tidak dipindah menurut keputusan migrasi"), `InvariantViolation = 'invariant_violation'` ("Pelanggaran invarian v2"), `AcceptedException = 'accepted_exception'` ("Pengecualian yang diterima"), `UnexplainedDifference = 'unexplained_difference'` ("Selisih tanpa penjelasan"), `OwnerSample = 'owner_sample'` ("Contoh uji pemilik").

- [ ] **Step 1: Tulis test yang gagal**

```php
it('returns the copied path, size, and extension', function () {
    putLegacy('private/books/4/a.PDF', 'abc');
    $file = legacyContext()->files->importFile('luaran', LegacyRow::of('books', (object) ['id' => 4, 'file_path' => 'private/books/4/a.PDF']), 'file_path', new DocumentRule);
    expect($file->path)->toBe('legacy/books/4/a.PDF')->and($file->bytes)->toBe(3)->and($file->extension)->toBe('pdf')
        ->and(DB::table('legacy_files')->value('target_disk'))->toBe('local');
});
it('copies onto another disk under its own prefix', function () {
    $public = Storage::fake('public');
    putLegacy('private/post_files/2/b.pdf', 'xy');
    $file = legacyContext()->files->onDisk('public', 'announcements/legacy/')->importFile('pengumuman', LegacyRow::of('post_files', (object) ['id' => 2, 'file_path' => 'private/post_files/2/b.pdf']), 'file_path', new DocumentRule);
    expect($file->path)->toBe('announcements/legacy/post_files/2/b.pdf')->and($public->exists($file->path))->toBeTrue()
        ->and(DB::table('legacy_files')->where('source_id', 2)->value('target_disk'))->toBe('public');
});
it('keeps import() returning the path only', function () { /* import() === importFile()->path; kolom kosong → null */ });
it('labels every new finding code', function () {
    expect(FindingCode::InactiveRow->label())->toBe('Baris nonaktif di v1, tidak dipindah')
        ->and(FindingCode::UnexplainedDifference->label())->toBe('Selisih tanpa penjelasan');
});
```

- [ ] **Step 2: Jalankan, pastikan gagal.** `$PEST tests/Feature/LegacyMigration/Files/LegacyFilesTest.php tests/Feature/LegacyMigration/MigrationReportTest.php`. Expected: FAIL `Call to undefined method importFile()` / kolom `target_disk` tidak ada. Tempel keluarannya.
- [ ] **Step 3: Implementasi** migration, `ImportedFile`, `LegacyFiles` (konstruktor menerima `string $diskName = PrivateUploadDisk::NAME, string $prefix = 'legacy/'`; `fromConfig` tidak berubah), kode temuan.
- [ ] **Step 4: Jalankan lagi**, Expected: PASS, termasuk seluruh `tests/Feature/LegacyMigration/Files/`.
- [ ] **Step 5: Commit** `feat(legacy): disk target file v1 dan kode temuan MIG-5`

### Task 2: Langkah `luaran` untuk tabel berkolom file tunggal

**Files:**
- Create: `app/LegacyMigration/Outputs/{OutputMapper,MappedOutput,OutputValues,OutputWriter,OutputFiles}.php`, `app/LegacyMigration/Outputs/Mappers/{PublicationMapper,ArticleMapper,MeetingMapper,BookMapper,PksMapper}.php`, `app/LegacyMigration/Steps/MigrateResearchOutputs.php`
- Test: `tests/Unit/LegacyMigration/OutputValuesTest.php`, `tests/Feature/LegacyMigration/Steps/MigrateResearchOutputsTest.php`

**Interfaces:**
- Consumes: `LegacyFiles::importFile()` (Task 1), `MigratedSubmissions::load()/find()`, `ArchivedRows::read()`, `ChunkedCopy::BATCH`.
- Produces:
  - `interface OutputMapper { public function table(): string; public function outputType(): string; public function fileLabel(): string; public function fileColumn(): ?string; public function map(LegacyRow $row): MappedOutput; }` (`fileColumn` null untuk tabel berfile anak, Task 3).
  - `final readonly class MappedOutput { /** @param array<string, string|int|null> $metadata @param list<string> $invalid kolom v1 yang dikosongkan @param list<string> $derived kolom v1 yang diturunkan */ public function __construct(public string $outputType, public array $metadata, public array $invalid = [], public array $derived = [], public ?CarbonImmutable $createdAt = null) {} public function withCreatedAt(CarbonImmutable $at): self }`. `createdAt` menimpa `created_at` v1 yang kosong (Task 3). Kunci `metadata` = **semua** kunci spesifikasi tipe di `OutputTypeDefinitionSeeder::definitions()`, urut seperti di sana; yang tidak bersumber bernilai `null`.
  - `OutputValues::year(?string $text): array{0: ?int, 1: bool}` (tahun, apakah diturunkan dari teks lebih panjang); `OutputValues::yearOfDate(?string $date): ?int`; `OutputValues::url(?string $text): ?string`; `OutputValues::date(?string $text): ?string`; `OutputValues::text(?string $text): ?string` (trim, kosong → null).
  - `new OutputWriter(MigrationContext $c)`; `insert(LegacyRow $row, MappedOutput $out, int $submissionId, int $createdBy): int` menulis `research_outputs` (`metadata` JSON; `created_at` = v1, lalu `$out->createdAt`, lalu `updated_at` pengajuan v2 dengan `derived_value`), mencatat `IdMap` `({table}, id) → research_outputs`, dan melaporkan `invalid_value`/`derived_value` per kolom (`"{kolom}: dikosongkan"`, `"{kolom}: tahun diambil dari teks"`).
  - `new OutputFiles(MigrationContext $c, string $label)`; `attach(LegacyRow $fileRow, string $column, int $outputId, int $n): bool` menulis `research_output_files` (`file_path`, `original_name = "Bukti {label} {n}.{ext}"`, `size`, timestamp baris file).
  - `MigrateResearchOutputs::NAME = 'luaran'`; konstruktor tanpa argumen; `mappers(): list<OutputMapper>` urutan `publication_histories, articles, meeting_histories, books, pks` (Task 3 menambah dua). Tabel jenis `journal_types`, `meeting_types` diarsip lewat `ArchivedRows::read`. `RowCount` per tabel sumber → `research_outputs`, dan satu `RowCount('luaran', 'files', n, 'research_output_files', m)` per tabel yang punya file.

- [ ] **Step 1: Tulis test yang gagal**

```php
// OutputValuesTest
it('takes the first four digit year', function (string $text, ?int $year, bool $derived) {
    expect(OutputValues::year($text))->toBe([$year, $derived]);
})->with([['2024', 2024, false], ['2024 (submitted)', 2024, true], ['2024/2025', 2024, true], ['januari 2023', 2023, true],
    ['Belum terbit', null, false], ['-', null, false], ['24', null, false], ['', null, false]]);
it('keeps only http urls', function () { /* 'https://a.id/x' tetap; 'www.a.id', '-', '.' → null */ });
it('keeps only Y-m-d dates', function () { /* '2026-02-03' tetap; '2026-2-3', '' → null */ });

// MigrateResearchOutputsTest (fixture: pengajuan v1 #10 → FormSubmission Approved, submitted_by = pengusul)
it('maps a publication to an article with every spec key', function () {
    // journal_type_id 1 (Internasional), tahun '2024 (submitted)', url 'https://j.id/1', file_path_bukti ada di storage
    // metadata === ['title' => ..., 'journal_name' => ..., 'journal_type' => 'international', 'year' => 2024, 'doi' => null, 'url' => 'https://j.id/1']
    // ids(DerivedValue) === [publikasi id]; created_by === submitted_by; created_at = created_at v1
    // research_output_files: original_name 'Bukti Artikel 1.pdf', size 3
});
it('leaves spec keys without a v1 column empty', function () {
    // articles → journal_name null, journal_type null, year dari tanggal; books → publisher null, isbn null;
    // meeting_histories → meeting_type null, description = abstrak
});
it('maps a pks with an open end date', function () { /* tanggal_selesai null → end_date null, involved_parties = pihak_terlibat */ });
it('empties invalid values and reports them', function () { /* url 'www.x' → null + InvalidValue; tahun 'Belum terbit' → null + InvalidValue */ });
it('skips outputs of unmigrated submissions', function () { /* ids(OrphanReference) === [id]; tidak ada research_outputs */ });
it('keeps the output when its file is missing', function () { /* research_outputs ada, research_output_files 0, ids(MissingFile) === [id] */ });
it('shows a migrated output with empty required keys', function () {
    // Review Focus 3: luaran article tanpa journal_name → GET route detail luaran dan halaman kelola pengajuan 200 untuk pengusul
});
```

- [ ] **Step 2: Jalankan, pastikan gagal** (`OutputValues` tidak ada). Tempel keluarannya.
- [ ] **Step 3: Implementasi** sesuai Interfaces dan keputusan builder 3–6. Nilai `journal_type`, `ip_type` tak berpadanan → null + `invalid`. Kolom sumber hanya dibaca lewat `LegacyRow`.
- [ ] **Step 4: Jalankan lagi**, Expected: PASS.
- [ ] **Step 5: Commit** `feat(legacy): langkah luaran untuk publikasi, artikel, pertemuan, buku, PKS`

### Task 3: HKI dan prototipe beserta file anaknya

**Files:**
- Create: `app/LegacyMigration/Outputs/Mappers/{IntellectualPropertyMapper,PrototypeMapper}.php`, `app/LegacyMigration/Outputs/ChildFiles.php`
- Modify: `app/LegacyMigration/Steps/MigrateResearchOutputs.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateResearchOutputsTest.php`

**Interfaces:**
- Consumes: `OutputMapper`, `OutputWriter`, `OutputFiles` (Task 2).
- Produces:
  - `IntellectualPropertyMapper(array<int, string> $typeNames)` dan `PrototypeMapper()`; `fileColumn()` null. Nama jenis dibaca lewat `ArchivedRows::read` (`intellectual_property_types`, `prototype_types`), di-trim.
  - `ChildFiles::load(MigrationContext $c, string $table, string $parentColumn): array<int, list<LegacyRow>>` (induk v1 → baris file urut id), mengarsip tabel file sekali.
  - `mappers()` sekarang tujuh, HKI dan prototipe terakhir. Untuk HKI ber-`created_at` kosong, langkah memanggil `withCreatedAt()` dengan `created_at` file anak tertua. File anak yang induknya tidak dipindah → `orphan_reference` pada tabel file.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('maps an intellectual property with its files in order', function () {
    // tipe 'Hak Cipta' → ip_type 'copyright'; tanggal '2025-08-01' → registration_date; registration_number, status null
    // dua file → 'Bukti HKI 1.pdf', 'Bukti HKI 2.pdf'
});
it('maps every used v1 ip type', function () { /* Paten Sederhana → simple_patent, Paten (Biasa) → patent, Desain Industri → industrial_design, Merk → trademark; 'Rahasia Dagang' → null + InvalidValue */ });
it('dates an undated intellectual property by its oldest file', function () { /* created_at null → created_at file tertua; ids(DerivedValue) memuat id HKI */ });
it('maps every prototype type to other', function () { /* 'Produk Inovasi' → prototype_type 'other', name = judul_penelitian */ });
it('keeps a prototype without files', function () { /* research_outputs ada, research_output_files 0, tanpa temuan */ });
it('reports child files of unmigrated parents', function () { /* ids(OrphanReference) memuat id prototype_files */ });
```

- [ ] **Step 2: Jalankan, pastikan gagal.** Tempel keluarannya.
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan lagi** `MigrateResearchOutputsTest`, Expected: PASS.
- [ ] **Step 5: Commit** `feat(legacy): luaran HKI dan prototipe beserta filenya`

### Task 4: Langkah `pengumuman`

**Files:**
- Create: `app/LegacyMigration/Announcements/{PostVisibility,PostFiles}.php`, `app/LegacyMigration/Steps/MigrateAnnouncements.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateAnnouncementsTest.php`

**Interfaces:**
- Consumes: `LegacyFiles::onDisk()`, `importFile()` (Task 1), `AnnouncementFileStore::DISK`, `AnnouncementHtml::sanitize()`, `ColumnText`.
- Produces:
  - `MigrateAnnouncements::NAME = 'pengumuman'`. Membaca `post_statuses`, `post_file_statuses` lewat `ArchivedRows::read`, lalu `posts`, `post_files` (masing-masing diarsip sekali). `IdMap` `(posts, id) → announcements`. `RowCount` posts → announcements dan post_files → announcement_files.
  - `PostVisibility::hiddenInV1(LegacyRow $post, list<LegacyRow> $activeFiles, array<int, string> $statusNames): bool` (status bukan "Aktif" atau tanpa file Aktif).
  - `PostFiles::attach(MigrationContext $c, LegacyRow $file, int $announcementId, int $n): bool` memakai `$c->files->onDisk(AnnouncementFileStore::DISK, 'announcements/legacy/')`, menulis `announcement_files` (`file_name = "Lampiran {n}.{ext}"`, `mime_type` = `Storage::disk('public')->mimeType()`, `file_size` = `bytes`).

- [ ] **Step 1: Tulis test yang gagal**

```php
it('publishes an active v1 post as a public announcement', function () {
    // post Aktif + file Aktif; isi '<p>a</p><script>x</script>'
    // announcements: type 'public', created_by = user v2, content === AnnouncementHtml::sanitize(isi), expired_at null, timestamp v1
});
it('lets a guest download the migrated attachment', function () {
    // Review Focus 1: AnnouncementDetailData::from(...)->files[0]->url === Storage::disk('public')->url(path)
    // dan Storage::disk('public')->exists(path); file_name 'Lampiran 1.pdf', mime_type 'application/pdf'
});
it('hides posts that v1 did not show', function () { /* status Tidak Aktif → expired_at = updated_at; tanpa file Aktif → sama; ids(DerivedValue) */ });
it('drops inactive attachments', function () { /* post_files Tidak Aktif → tidak ada announcement_files; ids(InactiveRow) === [id] */ });
it('reports posts of unmigrated authors', function () { /* ids(OrphanReference) */ });
```

- [ ] **Step 2: Jalankan, pastikan gagal.** Tempel keluarannya.
- [ ] **Step 3: Implementasi** sesuai keputusan builder 7–8.
- [ ] **Step 4: Jalankan lagi**, Expected: PASS.
- [ ] **Step 5: Commit** `feat(legacy): langkah pengumuman dan lampirannya`

### Task 5: Langkah `aktivitas`

**Files:**
- Create: `app/LegacyMigration/Activity/ActivityRow.php`, `app/LegacyMigration/Steps/MigrateActivityLogs.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateActivityLogsTest.php`

**Interfaces:**
- Consumes: `AuditTrail::LOG_NAME`, `IdMap::find('users', id, 'users')`.
- Produces:
  - `MigrateActivityLogs::NAME = 'aktivitas'`; `MigrateActivityLogs::METHODS = ['POST', 'PUT', 'PATCH', 'DELETE']` (keputusan builder 1).
  - Sumber dibaca dengan `select(['id', 'user_id', 'url', 'method', 'created_at'])`, `whereIn('method', METHODS)`, `lazyById(ChunkedCopy::BATCH)`, insert per 500 baris. **Tidak** memakai `ChunkedCopy` (yang memuat seluruh tabel) dan **tidak** mengarsip.
  - `ActivityRow::of(LegacyRow $row, int $userId): array{log_name: string, description: string, causer_type: string, causer_id: int, properties: string, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}`; `ActivityRow::path(string $url): string` (path URL, `'/'` bila kosong, tanpa query/fragmen).
  - `RowCount('aktivitas', 'user_activity_logs', <baris ber-method METHODS>, 'activity_log', <ditulis>)`; `report->sourceRows('user_activity_logs', <semua baris>)`; satu `Finding('aktivitas', NotMigrated, 'user_activity_logs', null, "{n} baris GET/HEAD (keputusan builder MIG-5 butir 1)")`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('writes state changing v1 requests to the audit log', function () {
    // POST https://simpas.itk.ac.id/user/praPengajuan?nama=x → description 'Aktivitas SIMPAS v1 (POST)',
    // properties == ['legacy_id' => 1, 'method' => 'POST', 'path' => '/user/praPengajuan'], causer = user v2, subject null, created_at v1
});
it('summarises page views instead of moving them', function () { /* 2 GET + 1 HEAD → 0 baris, satu NotMigrated dengan detail '3 baris GET/HEAD ...' */ });
it('never reads request bodies', function () {
    // request_payload/response_body berisi teks penanda → tidak ada di activity_log, legacy_records tanpa source_table user_activity_logs
});
it('offers one audit action per method', function () {
    // Review Focus 2: AuditLogList::run(operator, filters kosong)['actionOptions'] memuat 'Aktivitas SIMPAS v1 (POST)'
    // dan jumlah opsi berawalan 'Aktivitas SIMPAS v1' === jumlah method berbeda
});
it('reports rows of unmigrated users', function () { /* ids(OrphanReference) */ });
```

- [ ] **Step 2: Jalankan, pastikan gagal.** Tempel keluarannya.
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan lagi**, Expected: PASS.
- [ ] **Step 5: Commit** `feat(legacy): langkah aktivitas ke log audit`

### Task 6: `legacy:verify` dan rekonsiliasi

**Files:**
- Create: `app/LegacyMigration/Verify/{Verifier,VerifyContext,MigrateReportJson,CountPairs}.php`, `app/LegacyMigration/Verify/Reconciliation/{RowCounts,FundsPerPeriod,StatusPerPeriod,FileManifest,TableCoverage}.php`, `app/Console/Commands/LegacyVerify.php`
- Test: `tests/Feature/LegacyMigration/Verify/{RowCountsTest,FundsPerPeriodTest,StatusPerPeriodTest,FileManifestTest,TableCoverageTest,LegacyVerifyCommandTest}.php`

**Interfaces:**
- Consumes: `MigrationReport`, `ReportStore`, `LegacySource`, `IdMap`, `FormV1Structure::forType()->fieldIds['total_dana']`, `Rupiah`, `LegacyTables::TECHNICAL`.
- Produces:
  - `interface VerifyCheck { public function name(): string; public function run(VerifyContext $c): void; }` (dipakai juga invarian, Task 7). `final readonly class VerifyContext { public function __construct(public LegacySource $source, public MigrationReport $report, public MigrateReportJson $migrate) {} }`. Temuan memakai `step = $check->name()`.
  - `MigrateReportJson::read(string $path): self`; `latest(): self` (berkas `legacy-migration/migrate-*.json` terbaru di disk `local`); `counts(): list<array{step,source_table,source_rows,target_table,target_rows}>`; `skippedIds(string $step, string $sourceTable): int` = jumlah `source_id` berbeda dengan kode di `CountPairs::SKIP_CODES`; `failed(): bool`.
  - `CountPairs::ONE_TO_ONE`: `array<string, list<string>>` langkah → tabel sumber yang ditulis satu baris per baris sumber: `pengguna: users`, `pengajuan: submissions`, `rab: submission_budget_plans`, `target-luaran: submission_outers`, `review: reviewer_submission_revisions`, `revisi: submission_revisions, revision_fixes`, `penilaian-monev: submission_monevs`, `luaran`: ketujuh tabel luaran, `pengumuman: posts, post_files`, `aktivitas: user_activity_logs`. Implementer memastikan tiap entri dengan membaca `RowCount` langkahnya; entri yang ternyata bukan 1:1 dikeluarkan dengan komentar alasannya. `CountPairs::SKIP_CODES` = OrphanReference, SkippedByRule, InvalidValue, UnknownStatus, DuplicateRow, UnsentDraft, EmptyRow, InactiveRow.
  - `RowCounts` (`rekonsiliasi-baris`): setiap hitungan laporan migrasi menjadi `RowCount` di laporan verify; untuk pasangan `ONE_TO_ONE`, `source − target − skippedIds > 0` → `UnexplainedDifference` (`"{n} baris {tabel} hilang tanpa temuan"`). Selisih negatif hanya tampil di tabel.
  - `FundsPerPeriod` (`rekonsiliasi-dana`): per periode v1, atas pengajuan v1 yang ber-`legacy_id` di v2: jumlah `total_dana` v1 = jumlah isian `total_dana` v2, dan jumlah `submission_budget_plans.total` = jumlah `budget_line_items.total`. Beda → `UnexplainedDifference` (sumber `submission_periods`, id periode v1, detail hanya nama kolom dan selisih).
  - `StatusPerPeriod` (`rekonsiliasi-status`): per periode, kelompok v1 (`is_submitted = 0` dan bukan Disetujui → `draft`; Menunggu Persetujuan → `submitted|under_review`; Sedang Direvisi → `needs_revision`; Telah Direvisi → `resubmitted`; Disetujui → `approved`; Ditolak → `rejected`) dihitung dari v1 mentah, dibandingkan dengan status pengajuan induk v2 (submitted dan under_review digabung). Beda → `UnexplainedDifference`. Pengajuan yang dilewati laporan migrasi tidak dihitung di sisi v1.
  - `FileManifest` (`rekonsiliasi-file`): tiap `legacy_files` `copied`: ada di `target_disk`, ukuran dan SHA-256 sama; beda → `UnexplainedDifference` (sumber = `source_table`/`source_id` baris manifest). `RowCount` per status.
  - `TableCoverage` (`rekonsiliasi-tabel`): tabel dump − `TECHNICAL` − `user_activity_logs` yang tidak punya baris di `legacy_records` dan tidak kosong di v1 → `UnexplainedDifference`; tabel kosong → `report->notChecked(...)`.
  - `Verifier::run(VerifyContext $c): void` menjalankan cek urut (rekonsiliasi lalu invarian Task 7); cek yang melempar exception dicatat `report->fail($name, ...)` dan cek lain tetap jalan.
  - `php artisan legacy:verify {--migrate-report= : JSON laporan legacy:migrate} {--report=}`: laporan jenis `verify`; kode keluar 1 bila laporan migrasi gagal, ada `fail`, `InvariantViolation`, atau `UnexplainedDifference`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('flags rows lost without a finding', function () {
    // Review Focus 4: JSON migrasi: pengajuan submissions 3 → form_submissions 1 dengan satu OrphanReference
    // → 3 − 1 − 1 = 1 > 0 → satu UnexplainedDifference; perintah keluar 1
});
it('accepts differences explained by skip findings', function () { /* 3 → 1, dua temuan berbeda id → tanpa temuan, keluar 0 */ });
it('ignores pairs that are not one to one', function () { /* laporan-monev 10 → 3 → tidak ada temuan */ });
it('compares funds per period', function () { /* total_dana v1 '15000000.00' + '5000000' vs isian v2 20000000 → cocok; ubah satu isian → UnexplainedDifference periode itu */ });
it('compares status buckets per period', function () { /* Menunggu Persetujuan v1 cocok dengan under_review v2; satu induk dihapus → beda */ });
it('rechecks every copied file against the manifest', function () { /* isi file diubah sesudah migrasi → UnexplainedDifference sumber tabel/id */ });
it('lists v1 tables nobody migrated', function () { /* tabel berisi tanpa legacy_records → temuan; tabel kosong → notChecked */ });
it('keeps running other checks after one throws', function () { /* cek palsu melempar → report fail + cek berikutnya tetap jalan, keluar 1 */ });
it('reads the newest migrate report by default', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.** Tempel keluarannya.
- [ ] **Step 3: Implementasi.** Daftar cek di `Verifier` dibangun dari container seperti `StepRegistry`.
- [ ] **Step 4: Jalankan lagi** `tests/Feature/LegacyMigration/Verify`, Expected: PASS.
- [ ] **Step 5: Commit** `feat(legacy): legacy:verify dan rekonsiliasi`

### Task 7: Pemeriksa invarian dan contoh uji pemilik

**Files:**
- Create: `app/LegacyMigration/Verify/Invariants/{SubmissionInvariants,ReviewInvariants,AccessInvariants,OutputInvariants,IdentityInvariants,AnnouncementInvariants}.php`, `app/LegacyMigration/Verify/{FileGaps,OwnerSamples}.php`
- Modify: `app/LegacyMigration/Verify/Verifier.php`
- Test: `tests/Feature/LegacyMigration/Verify/{SubmissionInvariantsTest,ReviewInvariantsTest,AccessInvariantsTest,OutputInvariantsTest,IdentityInvariantsTest,AnnouncementInvariantsTest,OwnerSamplesTest}.php`

**Interfaces:**
- Consumes: `VerifyCheck`, `VerifyContext` (Task 6); `RequiredFieldGuard::missingFields`, `ResearchOutputMetadata::validated`, `AnnouncementHtml::sanitize`, `FormSubmission::isAccessibleBy`.
- Produces: setiap kelas `implements VerifyCheck`, hanya membaca pengajuan ber-`legacy_id` (anak: induknya ber-`legacy_id`) dan data hasil migrasi. Temuan: `InvariantViolation` atau `AcceptedException`, sumber `form_submissions`/`research_outputs`/`users`/`announcements` + id v2, detail menyebut kode BR.
  - `FileGaps::forSubmission(int $legacyId): bool`: ada `legacy_files` berstatus bukan `copied` dari `submissions` id itu atau dari `submission_additional_files` milik pengajuan v1 itu (dibaca dari v1).
  - `SubmissionInvariants` (`invarian-pengajuan`): (a) BR-SM-02/BR-FE-11 pengajuan dan laporan anak `is_submitted` dengan `missingFields` tidak kosong → `AcceptedException` bila semua field yang kurang bertipe file dan `FileGaps` benar untuk pengajuan (induk), selain itu `InvariantViolation`; (b) BR-MON-01 anak dengan induk bukan `approved` → pelanggaran; (c) BR-SM-01 lebih dari satu induk per (`submitted_by`, periode, skema) dengan syarat sama dengan index `one_active_submission_per_period_scheme` (induk, `is_submitted`, bukan `rejected`/`withdrawn`) → `AcceptedException` per id ("desain §5 butir 7").
  - `ReviewInvariants` (`invarian-review`): `under_review`, `needs_revision`, `resubmitted` tanpa `submission_reviewers` aktif → pelanggaran; `approved`/`rejected` tanpa reviewer → `AcceptedException` ("ADR 0020 butir 3"); `under_review`/`resubmitted` tanpa putaran terbuka berpeserta → pelanggaran (keputusan builder MIG-4 butir 1).
  - `AccessInvariants` (`invarian-akses`, BR-SM-07): pengusul dan anggota `active` harus `isAccessibleBy` → pelanggaran bila tidak; pengguna yang hanya anggota `inactive` (bukan pengusul, bukan reviewer) tidak boleh → pelanggaran bila boleh.
  - `OutputInvariants` (`invarian-luaran`): BR-RO-01 induk bukan `approved` → pelanggaran; BR-RO-05 `output_type` tak terdaftar → pelanggaran; BR-RO-09 `ValidationException` dari `validated()`: bila semua kunci bermasalah bernilai null → `AcceptedException` ("isian wajib tanpa sumber v1: {kunci}"), selain itu pelanggaran; BR-RO-04 `ip`/`prototype` tanpa file → `AcceptedException`; BR-RO-02 `pks` pada jenis selain `OutputTypeDefinition.submission_type` → `AcceptedException` ("B32").
  - `IdentityInvariants` (`invarian-akun`, desain §5 butir 4): pengguna aktif hasil migrasi tanpa `email_verified_at` atau profilnya bukan `verified` → pelanggaran; pengajuan berjalan (`draft`, `submitted`, `under_review`, `needs_revision`, `resubmitted`) dengan pengusul nonaktif atau terhapus → pelanggaran; pengajuan diputus dengan pengusul nonaktif → `AcceptedException`.
  - `AnnouncementInvariants` (`invarian-pengumuman`): `content !== AnnouncementHtml::sanitize(content)` → pelanggaran; lampiran yang tidak ada di disk `public` → pelanggaran.
  - `OwnerSamples` (`contoh-uji-pemilik`): `OwnerSample` per butir keputusan builder 10, sumber `form_submissions` id v2, detail `"jenis {nama jenis v2}, {status}, v1 #{legacy_id}"`.
  - `Verifier` menjalankan keenam invarian lalu `OwnerSamples`, sesudah rekonsiliasi.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('accepts a missing required file when the v1 file was not copied', function () { /* field file wajib kosong + legacy_files missing untuk submissions legacy_id → AcceptedException */ });
it('flags a missing required text answer', function () { /* field teks wajib kosong → InvariantViolation */ });
it('flags monev under a parent that is not approved', function () {});
it('accepts v1 duplicate active submissions', function () {});
it('accepts decided submissions without reviewers but not running ones', function () {});
it('flags a running review without an open round', function () {});
it('lets proposer and active members in and keeps inactive members out', function () {});
it('accepts output keys v1 never stored but flags invalid ones', function () { /* journal_name null → Accepted; journal_type 'x' → Violation */ });
it('accepts a pks on a research submission as B32', function () {});
it('flags an active migrated user without a verified profile', function () {});
it('flags unsanitised announcement content', function () {});
it('picks one sample per type and status', function () { /* dua Approved Penelitian → legacy_id terkecil; batas 25 */ });
```

- [ ] **Step 2: Jalankan, pastikan gagal.** Tempel keluarannya.
- [ ] **Step 3: Implementasi.** Kueri per pengajuan dimuat per 500 (`chunkById`); `isAccessibleBy` dipanggil pada model yang sudah memuat relasinya.
- [ ] **Step 4: Jalankan lagi** `tests/Feature/LegacyMigration/Verify`, Expected: PASS.
- [ ] **Step 5: Commit** `feat(legacy): pemeriksa invarian dan contoh uji pemilik`

### Task 8: Skrip latihan staging dan runbook hari pindah

**Files:**
- Create: `scripts/staging/migrate-v1.sh`, `tests/scripts/migrate-v1-test.sh`, `docs/runbook/hari-pindah-migrasi-v1.md`
- Modify: `docker/legacy-migration/README.md` (bagian "Latihan staging" menunjuk skrip dan runbook)

**Interfaces:**
- Produces:
  - `scripts/staging/migrate-v1.sh <dump.sql> <storage-v1-dir>` dari akar checkout VM, pola `reset-data.sh`: ketik ulang `SITE_HOST`; tolak bila `<dump>` atau `<storage>/private` tidak ada, atau keduanya di dalam checkout. Urutan: `artisan down --secret=<acak>` → `compose stop queue scheduler` → kosongkan `storage/app/private` dan `storage/app/public` (kecuali `.gitignore`) → `artisan migrate:fresh --force` → `artisan db:seed --class=ReferenceDataSeeder --force` → `docker compose -f docker/legacy-migration/compose.yml down -v` lalu `up -d --wait legacy-db` dengan `compose.restore.yml` dan `LEGACY_DUMP` → `docker network connect <jaringan staging> simpas-legacy-migration-legacy-db-1` → `docker compose -f docker/legacy-migration/compose.yml build runner` → `legacy:profile`, `legacy:migrate`, `legacy:verify` lewat `docker run --rm --network <jaringan staging> -u 33:33 -v "$PWD":/app -w /app -v <storage>:/legacy-storage:ro -e LEGACY_STORAGE_PATH=/legacy-storage -e LEGACY_DB_HOST=simpas-legacy-migration-legacy-db-1 -e LEGACY_DB_PORT=3306 <image runner>` → `down -v` container v1.
  - Durasi tiap tahap (`date +%s`) ditulis ke `storage/app/private/legacy-migration/durasi-<waktu>.txt` dan dicetak, bersama path laporan dan URL bypass `https://$SITE_HOST/<secret>`.
  - **Tidak** ada `artisan up` atau `compose start queue scheduler`, juga saat gagal; trap hanya membuang container v1. Go/no-go (runbook langkah 6) yang menyalakannya.
  - `tests/scripts/migrate-v1-test.sh`: menjalankan skrip dengan `docker` palsu di `PATH` yang mencatat argumen (dan menjawab `read` lewat stdin), lalu memeriksa urutan perintah, tidak adanya `artisan up`/`start queue`, dan penolakan argumen yang salah. Tidak didaftarkan di `composer run quality`; dijalankan manual (`bash tests/scripts/migrate-v1-test.sh`) dan disebut di runbook.
  - Runbook (desain §6.8): persiapan (P1, P2, P4, P9 terjawab; templat `period_dates.php` dari periode aktif dump terakhir), latihan (`migrate-v1.sh` di staging, ulang sampai laporan verify bersih), hari pindah langkah 0–7 dengan perintah persis (dump v1 `mysqldump --single-transaction --routines`, `rsync` dari README, `php artisan down` di v1), bagian go (`artisan up`, `compose start queue scheduler`), no-go (v1 `artisan up`, v2 tetap down), dan pembersihan (§6.9: hapus dump dan salinan storage, `down -v`).

- [ ] **Step 1: Tulis test skrip yang gagal** (`tests/scripts/migrate-v1-test.sh`: kasus urutan, kasus "tidak menyalakan", kasus argumen hilang).
- [ ] **Step 2: Jalankan**, `bash tests/scripts/migrate-v1-test.sh`, Expected: FAIL (skrip belum ada). Tempel keluarannya.
- [ ] **Step 3: Implementasi** skrip (`set -euo pipefail`, `shellcheck` bersih bila tersedia) dan runbook.
- [ ] **Step 4: Jalankan lagi**, Expected: PASS.
- [ ] **Step 5: Commit** `feat(legacy): skrip latihan staging dan runbook hari pindah`

### Task 9: Rangkaian ujung ke ujung, dokumentasi, latihan lokal

**Files:**
- Modify: `app/LegacyMigration/StepRegistry.php`, `tests/Feature/LegacyMigration/StepRegistryTest.php`, `docker/legacy-migration/README.md`, `docs/plans/2026-11-23-migrasi-v1-roadmap.md`, `docs/plans/2026-11-11-fase-reuse-catatan-bug.md` (B32), `docs/plans/keputusan-pemilik.md` (P12–P14)
- Test: `tests/Feature/LegacyMigration/OutputAnnouncementMigrationTest.php`

**Interfaces:**
- Produces: urutan `organisasi, komponen-rab, skema, pengguna, profil, reviewer, form-v1, periode, pengajuan, anggota, mahasiswa, mitra, rab, target-luaran, evaluasi-proposal-v1, evaluasi-monev-v1, review, revisi, putaran, laporan-monev, penilaian-monev, luaran, pengumuman, aktivitas, tindak-lanjut`.

- [ ] **Step 1: Tulis test yang gagal**

```php
// OutputAnnouncementMigrationTest: fixture kecil tabel MIG-2..5, storage sementara berisi satu file HKI dan satu lampiran post,
// legacy:migrate lalu legacy:verify lewat perintah
it('shows the proposer their migrated outputs', function () {});
it('shows a guest the migrated announcement with its attachment', function () {});
it('passes verification on a clean fixture', function () { /* legacy:verify keluar 0, tanpa InvariantViolation/UnexplainedDifference */ });
it('archives every source table at most once', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal** (langkah belum terdaftar). Tempel keluarannya.
- [ ] **Step 3: Implementasi** pendaftaran langkah, perbarui `StepRegistryTest`.
- [ ] **Step 4: Gate penuh**, satu per satu dengan watchdog: `composer run quality` di container (`env COMPOSER_PROCESS_TIMEOUT=0`), `npm run quality`. Baca hasilnya; kegagalan dilaporkan apa adanya.
- [ ] **Step 5: Latihan lokal dengan dump asli** (urutan README "Urutan siap target", database kosong `simpas_migrasi`, storage kosong atau salinan pemilik): isi sementara `schemes.php`, `rules.php`, `period_dates.php` **tanpa di-commit**, jalankan `legacy:migrate` lalu `legacy:verify`, catat durasi keduanya, hitungan MIG-5, jumlah temuan per kode, dan daftar pelanggaran. Cocokkan dengan "Fakta dari dump" (1.079 luaran, 13 pengumuman, 34.111 entri aktivitas). Pelanggaran yang ternyata bug migrasi diperbaiki dengan test sebelum lanjut; yang hanya karena storage kosong harus tampil sebagai `AcceptedException`. Kembalikan berkas sementara (`git checkout -- database/legacy`), buang `simpas_migrasi` dan `storage/app/private/legacy/`, `storage/app/public/announcements/legacy/`.
- [ ] **Step 6: Dokumentasi.** README: bagian MIG-5 (langkah, keputusan builder 1–10, `legacy:verify`, hasil latihan lokal). Roadmap: MIG-5 **selesai kode**, latihan staging menunggu P13. Catatan terpusat: **B32** (`ResearchOutputGuard` membandingkan nama jenis pengajuan dengan `'CommunityService'`, padahal jenis v2 bernama Indonesia, jadi PKS tidak pernah tersedia; perbaikan: kode jenis pengajuan atau pencocokan terkendali, dengan test berdata seeder nyata). `keputusan-pemilik.md`: P12 (butir 1 paling atas), P13, P14.
- [ ] **Step 7: Commit** `feat(legacy): rangkaian MIG-5 dan latihan lokal`
