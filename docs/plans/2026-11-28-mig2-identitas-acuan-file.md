# MIG-2 Data Acuan, Identitas, File: Rencana Implementasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `php artisan legacy:migrate` memindahkan organisasi, katalog skema, komponen RAB, pengguna, profil, avatar, dan reviewer v1 ke database v2 kosong, sehingga user v1 login di v2 dengan password lamanya.

**Architecture:** Enam `Step` baru di `app/LegacyMigration/Steps/`, didaftarkan di `StepRegistry` menurut urutan FK. Setiap langkah membaca lewat `LegacySource`/`LegacyRow`, menulis lewat query builder, mencatat id di `IdMap`, mengarsipkan baris mentah lewat `ArchiveWriter`, dan melaporkan selisih lewat `MigrationReport`. File v1 disalin oleh `LegacyFiles` dari salinan rsync (hanya baca) ke disk privat v2 berawalan `legacy/`, dengan manifest SHA-256 di tabel `legacy_files`. Database v2 disiapkan dengan `ReferenceDataSeeder` (data acuan tanpa akun dummy).

**Tech Stack:** Laravel 13, PHP 8.4, PostgreSQL (target), MariaDB 10.11 (sumber), SQLite (fixture test), Spatie Permission, Pest.

**Spec:** [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) §5 butir 4, §6.1, §6.2 langkah 1–2, §6.5, §6.6, §6.9 · Peta: [`2026-11-23-migrasi-v1-roadmap.md`](2026-11-23-migrasi-v1-roadmap.md) · Rencana sebelumnya: [`2026-11-23-mig1-fondasi-profil-data.md`](2026-11-23-mig1-fondasi-profil-data.md) · Catatan: B29, M8, B25 di [`2026-11-11-fase-reuse-catatan-bug.md`](2026-11-11-fase-reuse-catatan-bug.md)

## Fakta dari dump (2026-11-28, hanya hitungan)

| Hal | Temuan | Akibat di rencana |
| --- | --- | --- |
| `users` | 592; hash semua `$2y$` (bcrypt); status Aktif 559, Diblokir 1, NULL 32; peran Dosen 550, Admin 6, Ketua Jurusan 2, Super Admin 1, Kaprodi 1, NULL 32; `email_verified_at` NULL 54 | 32 NULL = pendaftar yang belum verifikasi email (v1 baru mengisi peran + status saat verifikasi, `VerificationController`). 22 sisanya aktif: tanggal verifikasi diisi (desain §5.4). |
| `user_profiles` | 446, maksimal satu per user; 146 user tanpa profil (termasuk 32 pendaftar tadi); `study_program_id` tidak pernah NULL; 42 profil di prodi "ITK" (#23) | Prodi/jurusan "ITK" = organisasi institusi. |
| Kolom bergeser | 220 temuan profil, **semuanya** `kedaireka_id` berisi nama berkas; kolom lain di baris itu berbentuk normal; tidak ada yang sama dengan nama avatar v1 | Bukan pergeseran: sisa nama avatar v0. `kedaireka_id` tidak punya kolom v2, jadi cukup diarsip. Tidak ada aturan per id (B29 i). |
| Avatar | 199 path `private/avatar/...`: jpg 100, jpeg 69, png 27, **php6 1, shtml 1**, tanpa ekstensi 1 | Aturan foto v2 (`jpg/jpeg/png`, gambar, ≤ 2 MB) ditegakkan; yang lain ditolak dan dilaporkan. |
| `reviewers` | 318 baris untuk 190 profil (67 profil punya beberapa tahun); `tahun` 2014–2026; status Aktif 101, Tidak Aktif 217; 114 profil tidak pernah Aktif; peran Reviewer Dokumen 316, PPK 2 | v2: satu reviewer per orang (BR-IAM-11), masa tugas diturunkan dari tahun + status. |
| Organisasi | 7 `faculties` (= jurusan v2) dan 26 `study_programs`; semua nama cocok dengan `OrganizationSeeder` kecuali "ITK" dan "Magister Manajemen Teknologi" | Cocokkan nama; yang tidak ada dibuat dan dilaporkan. |
| Skema | 6 jenis pengajuan, 14 jenis skema, 57 skema (21 aktif); v1 tidak punya kode, batas dana, batas anggota, durasi | v2 mewajibkan keempatnya: lihat Keputusan builder 6. |
| TKT | v1 menyimpan **rentang** ("1-3", "4-6", "7-9", "1-9", "-"), v2 menyimpan **level** 1–9 | Rentang menjadi daftar TKT yang diizinkan per skema. TKT pengajuan (satu rentang) diurus MIG-3. |
| Fokus riset | 225 baris, sebagian besar "lainnya" + teks bebas per pengajuan; v2 tidak punya tabel fokus riset | Pindah ke MIG-3 sebagai isian Form v1. |
| Telepon / NIDN / nama | Tidak ada yang melewati batas kolom v2 (32 / 32 / 255); 9 email berhuruf besar, 0 berspasi | Email dipakai apa adanya (trim saja). |

## Prasyarat pemilik (sebelum Task 9 Step 4, latihan dengan dump asli)

1. **Batas skema aktif.** Isi `database/legacy/schemes.php` (dibuat Task 5, terisi 21 id + nama skema aktif v1): batas dana, batas anggota, durasi bulan. Tanpa itu langkah `skema` berhenti dengan daftar id.
2. **NIDN ganda (M8 butir 2).** Untuk 3 NIDN ganda (6 profil), tulis di `database/legacy/rules.php` bagian `fix`: `'user_profiles' => [<id> => ['nidn' => null]]` untuk profil yang **bukan** pemilik NIDN itu. Tanpa itu langkah `profil` berhenti dengan daftar id.
3. **Salinan storage v1.** `rsync` folder `storage/app/private` dari server v1 ke mesin ini (perintah di README, Task 3). Tanpa salinan, latihan memakai direktori kosong dan semua avatar tercatat "file hilang".
4. **Docker Desktop menyala** (image `simpas-ci:8.4` dan MariaDB migrasi hanya ada di sana).

## Keputusan builder (dicatat di README dan laporan; pemilik boleh membalik)

1. **Peran.** Super Admin → `admin`; Admin → `operator`, ditambah `researcher` bila profilnya pernah menjadi pengusul atau anggota pengajuan v1; Dosen, Ketua Jurusan, Kepala Program Studi, Penjamin Mutu, Tenaga Kependidikan, Dekan → `researcher` (desain §6.2 langkah 2, M7). Nama peran v1 dibaca dari tabel `roles`, bukan dari id.
2. **Pendaftar belum verifikasi** (status NULL): `is_active = true`, `email_verified_at = null`, peran `researcher`, profil `pending`. Ini persis keadaan pendaftar baru di v2 (`RegisterResearcher` + `MustVerifyEmail`), sehingga mereka bisa menyelesaikan verifikasi email di v2. Dilaporkan sebagai `unverified_registration`.
3. **Akun lain:** Aktif → `is_active = true`; Diblokir → `false`. Keduanya `verification_status = active`; `email_verified_at` kosong diisi waktu mulai langkah (desain §5.4).
4. **Nama user** dari `user_profiles.nama`; user tanpa profil memakai bagian lokal email, dilaporkan `derived_value`.
5. **Reviewer:** semua `internal` (v1 tidak mengenal reviewer eksternal; Reviewer Dokumen/PPK dan `hide_revision_detail` hanya diarsip). Masa tugas: mulai 1 Januari `min(tahun)`; berakhir 31 Desember `max(tahun baris Aktif)`. Tanpa baris Aktif: berakhir `min(31 Desember max(tahun), tanggal updated_at terakhir di Makassar)`, tidak lebih awal dari tanggal mulai, dilaporkan `derived_value`. Semua id baris v1 orang itu dipetakan ke satu reviewer v2 (MIG-4 butuh).
6. **Skema:** kode `V1-<id>` (v1 tidak punya kode dan akronimnya ganda: PKM, PDM, PMK, RKLN). Skema aktif wajib punya baris di `schemes.php`. Skema nonaktif tanpa baris memakai nilai turunan: batas dana = `total_dana` terbesar pengajuan v1 skema itu, batas anggota = `jumlah_anggota` terbesar, keduanya minimal 1; durasi 12 bulan. Semua nilai turunan dilaporkan `derived_value`; skema tetap nonaktif.
7. **TKT yang diizinkan** per skema = gabungan rentang `scheme_level_of_technology_readinesses` ("4-6" → 4, 5, 6); "-" berarti tidak ada TKT. Bentuk lain dilaporkan `invalid_value`.
8. **Arsip `users`** membuang `password`, `remember_token`, `last_session_id`, `session_expires_at` (rahasia; hash sudah ada di `users` v2).
9. **Fokus riset dan jenis luaran** pindah ke MIG-3: keduanya hanya dipakai pengajuan, dan fokus riset v1 tidak punya tabel padanan di v2.
10. **File yatim** (desain §6.5 butir 3) dipindai di MIG-5, sesudah semua langkah mencatat rujukannya di `legacy_files`. MIG-2 hanya menyalin yang dirujuk.

## Global Constraints

- Semua constraint MIG-1 tetap berlaku: sumber hanya dibaca; logika di `app/LegacyMigration/`; tanpa `@phpstan-ignore`, baseline, `assert()`, inline `@var`, cast pembungkam; tanpa cabang `app()->environment('testing')`; **tanpa data pribadi** di repo, laporan, log, pesan exception (hanya tabel, kolom, id, kode, hitungan); dump dan storage v1 tidak pernah di-commit.
- ADR 0020 keputusan 2: langkah **tidak pernah** memanggil Action, `event()`, Notification, `assignRole()`, atau `Model::create()` yang punya hook bermakna. Tulis lewat `DB::table()`. Peran ditulis langsung ke `model_has_roles` (`role_id`, `model_type = (new User)->getMorphClass()`, `model_id`), lalu `app(PermissionRegistrar::class)->forgetCachedPermissions()`.
- Timestamp v1 `created_at`/`updated_at`/`email_verified_at` dibaca `utcDateTime()`; ditulis apa adanya ke kolom v2.
- Setiap langkah: hormati `RuleBook` (`skipReason()` → temuan `skipped_by_rule` lalu lewati; `apply()` sebelum membaca kolom), tambah satu `RowCount` per pasangan tabel, arsipkan setiap tabel sumber yang dibaca.
- Nama langkah unik, huruf kecil, Indonesia: `organisasi`, `komponen-rab`, `skema`, `pengguna`, `profil`, `reviewer`.
- Komentar business rule menyebut kodenya (`// BR-IAM-11 — ...`). Teks yang tampil ke pengguna tanpa "—".
- Commit: subjek satu baris pendek, **tanpa** trailer `Co-Authored-By`.
- Sebelum phpstan/pest/vitest: `free -m` ≥ 3 GB available, satu langkah berat sekali jalan, dengan watchdog MemAvailable < 500 MB yang mematikan container.
- `$PEST` sama seperti MIG-1:
  ```bash
  docker run --rm --network host -v "$PWD":/app -w /app -u "$(id -u):$(id -g)" \
    -e DB_PORT=5433 -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" \
    -e APP_URL=http://localhost simpas-ci:8.4 ./vendor/bin/pest
  ```
  Database test = database dev pemilik; setelah gate tawarkan `migrate:fresh --seed` + `db:seed --class=EndToEndFlowSeeder`.

## Review Focus

1. **Path traversal dari database v1.** `avatar_file_path` berisi `private/avatar/../../.env` atau symlink di salinan rsync yang menunjuk ke luar root. Harus ditolak (`rejected_file`, "path tidak sah"), tidak pernah dibaca. Dipaku di Task 3.
2. **Unggahan berbahaya.** `x.php6`, `x.shtml`, atau `x.png` yang isinya teks. Tidak boleh tersalin ke disk v2 maupun menjadi `photo_path`. Dipaku di Task 3.
3. **Login gagal setelah migrasi.** Hash bcrypt v1 harus lolos `Auth::attempt()` di v2 (driver bcrypt, `hashing.verify`), akun Diblokir harus ditolak, pendaftar belum verifikasi harus bisa login tapi diarahkan ke verifikasi email. Dipaku di Task 6 dan Task 9.
4. **Rahasia bocor ke arsip.** `legacy_records` untuk `users` tidak boleh memuat hash password atau token sesi. Dipaku di Task 6.
5. **NIDN placeholder dianggap ganda.** `"-"`, `""`, `"000000"` dari banyak profil adalah kosong, bukan ganda; yang ganda sungguhan menghentikan langkah dengan id, tanpa nilai NIDN. Dipaku di Task 7.

---

## File Structure

| File | Tanggung jawab |
| --- | --- |
| `app/LegacyMigration/LegacySource.php` (ubah) | Pagar hanya-baca per koneksi PDO (B29 a) |
| `app/LegacyMigration/ArchiveWriter.php` (ubah) | Terima `MigrationReport`; buang byte NUL + temuan (B29 b) |
| `app/LegacyMigration/Report/ReportMarkdown.php` (ubah) | Escape `\|`, baris baru, backtick (B29 c) |
| `app/LegacyMigration/FailureDescription.php` (ubah) | Lokasi frame `app/LegacyMigration` (B29 d) |
| `app/LegacyMigration/MigrationRunner.php` (ubah) | Tolak nama langkah ganda (B29 e) |
| `app/LegacyMigration/{MigrationContext,LegacyMigrator}.php` (ubah) | Konteks memuat `LegacyFiles`; `ArchiveWriter`/`LegacyFiles` dibuat per jalan |
| `app/LegacyMigration/Report/FindingCode.php` (ubah) | Kode baru |
| `app/LegacyMigration/Exceptions/*.php` | `DuplicateStepName`, `InvalidStorageRoot`, `MissingReferenceData`, `DuplicateNidn`, `MissingSchemeLimits` |
| `database/seeders/{ReferenceDataSeeder,TechnologyReadinessLevelSeeder}.php`, `DatabaseSeeder.php` (ubah) | Acuan tanpa akun dummy; TKT 1–9 (B25) |
| `config/legacy.php` | `storage_path` (env `LEGACY_STORAGE_PATH`) |
| `database/migrations/2026_11_28_100000_create_legacy_files_table.php` | Manifest file |
| `app/LegacyMigration/Files/{LegacyFiles,FileRule,AvatarRule}.php` | Salin + verifikasi file v1 |
| `app/LegacyMigration/Steps/MigrateOrganizations.php` | `faculties`, `study_programs` → `organizations` |
| `app/LegacyMigration/Steps/MigrateBudgetComponents.php` | `budget_plan_components` → `budget_components` |
| `app/LegacyMigration/Steps/MigrateSchemeCatalog.php` + `app/LegacyMigration/SchemeLimits.php` + `database/legacy/schemes.php` | Jenis pengajuan, jenis skema, skema, TKT diizinkan |
| `app/LegacyMigration/Steps/MigrateUsers.php` + `app/LegacyMigration/Steps/RoleWriter.php` | `users` + peran |
| `app/LegacyMigration/Steps/MigrateProfiles.php` | `user_profiles` + profil minimal + avatar |
| `app/LegacyMigration/Steps/MigrateReviewers.php` | `reviewers` |
| `app/LegacyMigration/StepRegistry.php` (ubah) | Urutan enam langkah |
| `tests/Feature/LegacyMigration/Steps/*Test.php`, `tests/Feature/LegacyMigration/Files/*Test.php` | Test |
| `docker/legacy-migration/README.md`, catatan terpusat, roadmap (ubah) | Dokumentasi |

---

### Task 1: Pengerasan alat MIG-1 (B29 a–e, h; M8 butir 3)

**Files:**
- Modify: `app/LegacyMigration/LegacySource.php`, `ArchiveWriter.php`, `Report/ReportMarkdown.php`, `FailureDescription.php`, `MigrationRunner.php`, `LegacyMigrator.php`, `tests/Support/LegacyFixture.php` (`legacyContext()`), `quality-budget.txt`
- Create: `app/LegacyMigration/Exceptions/DuplicateStepName.php`
- Test: `tests/Feature/LegacyMigration/{LegacySourceTest,ArchiveWriterTest,MigrationReportTest,MigrationRunnerTest,IdMapTest,LegacyRowTest}.php`

**Interfaces:**
- Produces:
  - `ArchiveWriter::__construct(MigrationReport $report)`; `archive()` tidak berubah tanda tangannya. Byte `\0` di nilai teks dibuang sebelum `json_encode`, dan untuk tiap (baris, kolom) yang terkena ditambahkan `Finding('arsip', FindingCode::InvalidValue, $sourceTable, $id, "{$column} memuat byte NUL, dibuang dari arsip")`.
  - `LegacyMigrator::migrate()` membuat `new ArchiveWriter($report)` sendiri (hapus dari konstruktor). `legacyContext(?MigrationReport $report = null)` di fixture memakai report yang sama untuk konteks dan `ArchiveWriter`.
  - `DuplicateStepName::named(string $name)`: pesan `"Nama langkah ganda: {name}"`.

- [ ] **Step 1: Tulis test yang gagal**

```php
// LegacySourceTest
it('refuses writes through the legacy connection once the source is used', function () {
    legacyFixture('users');
    app(LegacySource::class)->count('users');
    expect(fn () => DB::connection(LegacySource::CONNECTION)->table('users')->insert(['id' => 1]))
        ->toThrow(QueryException::class);
});
it('guards a fresh connection after a purge', function () {
    legacyFixture('users'); app(LegacySource::class)->count('users');
    legacyFixture('users'); app(LegacySource::class)->count('users');
    expect(fn () => DB::connection(LegacySource::CONNECTION)->table('users')->insert(['id' => 1]))->toThrow(QueryException::class);
});

// ArchiveWriterTest
it('strips NUL bytes and reports the column without its value', function () {
    $report = new MigrationReport;
    (new ArchiveWriter($report))->archive('posts', [LegacyRow::of('posts', (object) ['id' => 3, 'isi' => "a\0b"])]);
    expect(DB::table('legacy_records')->value('payload'))->toContain('"ab"')
        ->and(ids($report, FindingCode::InvalidValue))->toBe([3])
        ->and($report->findings()[0]->detail)->toBe('isi memuat byte NUL, dibuang dari arsip');
});
it('stores 501 rows across two batches', function () {
    $rows = array_map(fn (int $i) => LegacyRow::of('t', (object) ['id' => $i]), range(1, 501));
    expect((new ArchiveWriter(new MigrationReport))->archive('t', $rows))->toBe(501)
        ->and(DB::table('legacy_records')->count())->toBe(501);
});

// IdMapTest
it('records 501 mappings and finds the last one', function () { /* recordMany 1..501 → find(501) === 1501 */ });
it('fails on recording the same pair twice', fn () => /* record twice → QueryException */);

// LegacyRowTest: nullableString int→'5', null→null; bool '1'/'0'/1/0/true/false, 'ya' → InvalidLegacyValue; toArray keeps column order and scalars.

// MigrationReportTest
it('escapes pipes, newlines and backticks in table cells and list items', function () {
    $report = new MigrationReport;
    $report->add(new Finding('x', FindingCode::InvalidValue, 't', 1, "a|b\nc`d"));
    expect($report->toMarkdown())->toContain('a\|b c\`d')->not->toContain("a|b\n");
});

// MigrationRunnerTest
it('refuses two steps with the same name before running any', function () {
    $ran = []; $context = legacyContext();
    expect(fn () => app(MigrationRunner::class)->run([fakeStep('a', $ran), fakeStep('a', $ran)], $context))
        ->toThrow(DuplicateStepName::class)->and($ran)->toBe([])
        ->and($context->report->toMarkdown())->toContain('- persiapan: '.DuplicateStepName::class);
});
it('names the failing line inside app/LegacyMigration', function () {
    expect(FailureDescription::of(MissingMapping::for('users', 1, 'users')))
        ->toMatch('/ di app\/LegacyMigration\/[A-Za-z\/]+\.php:\d+$/');
});
```

- [ ] **Step 2: Jalankan dan pastikan gagal**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: FAIL di test baru (QueryException tidak dilempar, konstruktor `ArchiveWriter` salah, `DuplicateStepName` tidak ada).

- [ ] **Step 3: Implementasi**

- `LegacySource::connection()`: sekali per objek PDO (`WeakMap<PDO, true>`), jalankan `SET SESSION TRANSACTION READ ONLY` untuk driver `mariadb`/`mysql` dan `PRAGMA query_only = ON` untuk `sqlite`. Driver lain: `RuntimeException('driver sumber tidak didukung')`. Perbarui docblock kelas (pagar struktural sudah ada). Test lama yang memanggil `legacyInsert()` sesudah memakai `LegacySource` harus diurutkan ulang (isi dulu, baru baca).
- `ReportMarkdown`: satu `escape(string): string` untuk sel tabel dan isi butir: `|` → `\|`, `` ` `` → ``\` ``, `\r\n`/`\n` → spasi.
- `FailureDescription::of()`: tambah `" di {path relatif dari base_path()}:{line}"` dari frame pertama (mulai dari `$e->getFile()`/`getLine()`, lalu `getTrace()`) yang file-nya di `app_path('LegacyMigration')`. Tanpa frame seperti itu: tanpa akhiran.
- `MigrationRunner::run()`: `guardUniqueNames($steps)` sebelum `guardKnownStep`.

- [ ] **Step 4: Jalankan test**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: PASS semua (termasuk test lama yang memakai `legacyContext()`).

- [ ] **Step 5: Turunkan plafon `max.mixed`**

Ubah `max.mixed` di `quality-budget.txt` dari 17 ke hitungan sekarang (M8 butir 3 menyebut 16; pesan gagal test memuat angka sebenarnya). Run: `$PEST tests/Unit/Architecture/QualityBudgetTest.php`. Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/LegacyMigration tests/Feature/LegacyMigration tests/Support/LegacyFixture.php quality-budget.txt
git commit -m "fix(legacy): pagar hanya-baca, NUL, escape laporan, nama langkah unik"
```

---

### Task 2: Seeder acuan tanpa akun dummy

**Files:**
- Create: `database/seeders/ReferenceDataSeeder.php`, `database/seeders/TechnologyReadinessLevelSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/Seeders/ReferenceDataSeederTest.php`

**Interfaces:**
- Produces: `ReferenceDataSeeder` memanggil, berurutan, `RoleSeeder`, `PermissionSeeder`, `FieldTypeSeeder`, `BudgetComponentSeeder`, `FormTypeSeeder`, `FacultySeeder`, `StudyProgramSeeder`, `OrganizationSeeder`, `PhaseTypeSeeder`, `OutputTypeDefinitionSeeder`, `NotificationChannelSeeder`, `TechnologyReadinessLevelSeeder`. `DatabaseSeeder` = `[ReferenceDataSeeder::class, DummyUserSeeder::class]`.
- `TechnologyReadinessLevelSeeder::LEVELS` = sama persis dengan `QaCatalog::TRLS` (1 Prinsip Dasar … 9 Sistem Terbukti Beroperasi), `firstOrCreate(['level' => $n], ['name' => ...])`. `QaCatalog::trls()` memakai konstanta seeder ini (hapus duplikat konstanta).

- [ ] **Step 1: Tulis test yang gagal**

```php
it('seeds reference data without any account', function () {
    $this->seed(ReferenceDataSeeder::class);
    expect(User::count())->toBe(0)
        ->and(TechnologyReadinessLevel::orderBy('level')->pluck('level')->all())->toBe(range(1, 9))
        ->and(Role::whereIn('name', ['researcher', 'operator', 'admin', 'reviewer_internal'])->count())->toBe(4)
        ->and(Organization::where('type', 'institution')->count())->toBe(1);
});
it('is idempotent', function () {
    $this->seed(ReferenceDataSeeder::class); $this->seed(ReferenceDataSeeder::class);
    expect(TechnologyReadinessLevel::count())->toBe(9);
});
```

Catatan: `reviewer_internal` hanya ada bila `PermissionSeeder::ROLE_PERMISSIONS` memuatnya (ya).

- [ ] **Step 2: Jalankan → FAIL** (`ReferenceDataSeeder` tidak ada). Run: `$PEST tests/Feature/Seeders/ReferenceDataSeederTest.php`
- [ ] **Step 3: Implementasi** sesuai Interfaces.
- [ ] **Step 4: Jalankan → PASS**, lalu `$PEST tests/Feature/Seeders tests/Feature/Qa` (bila ada) untuk memastikan QA seeder tetap jalan.
- [ ] **Step 5: Commit** `git commit -m "feat(seed): ReferenceDataSeeder dan TKT 1-9"`

---

### Task 3: Infrastruktur file v1

**Files:**
- Create: `config/legacy.php`, `database/migrations/2026_11_28_100000_create_legacy_files_table.php`, `app/LegacyMigration/Files/{LegacyFiles,FileRule,AvatarRule}.php`, `app/LegacyMigration/Exceptions/InvalidStorageRoot.php`
- Modify: `app/LegacyMigration/MigrationContext.php` (properti `public LegacyFiles $files`), `LegacyMigrator.php`, `Report/FindingCode.php`, `tests/Support/LegacyFixture.php`, `.env.example` (`LEGACY_STORAGE_PATH=`), `docker/legacy-migration/README.md`
- Test: `tests/Feature/LegacyMigration/Files/LegacyFilesTest.php`, `tests/Feature/LegacyMigration/LegacyMigrateCommandTest.php`

**Interfaces:**
- Produces:
  - `config('legacy.storage_path')`: path direktori yang memuat `private/` v1 (salinan rsync), env `LEGACY_STORAGE_PATH`, bawaan `null`.
  - Tabel `legacy_files`: `id`, `source_table` string, `source_id` bigint, `source_column` string, `source_path` text, `target_path` text nullable, `size` bigint nullable, `sha256` char(64) nullable, `status` string(16) (`copied`|`missing`|`rejected`), `reason` string nullable, `created_at`; unique (`source_table`, `source_id`, `source_column`). `legacy_files` ditambahkan ke `guardEmptyTarget()`.
  - `FindingCode::MissingFile = 'missing_file'` ("File hilang"), `RejectedFile = 'rejected_file'` ("File ditolak"), `CreatedReference = 'created_reference'` ("Data acuan dibuat karena tidak ada padanan"), `DerivedValue = 'derived_value'` ("Nilai diturunkan dari data lain"), `UnverifiedRegistration = 'unverified_registration'` ("Pendaftaran belum diverifikasi email"). Kode baru ditambahkan di akhir enum.
  - `interface FileRule { public function rejection(string $extension, int $bytes, string $absolutePath): ?string; }` alasan tanpa nilai, atau null bila boleh.
  - `AvatarRule implements FileRule`: ekstensi (huruf kecil) ∈ `jpg, jpeg, png`, else `'ekstensi tidak diizinkan'`; `finfo` MIME ∈ `image/jpeg, image/png`, else `'isi bukan gambar JPG/PNG'`; `$bytes <= 2048 * 1024`, else `'lebih dari 2 MB'` (sama dengan `ProfilePhotoRequest::photoRule()`).
  - `LegacyFiles::__construct(string $sourceRoot, Filesystem $disk, MigrationReport $report)`; `LegacyFiles::fromConfig(MigrationReport $report): self` (disk `PrivateUploadDisk::NAME`; lempar `InvalidStorageRoot` bila `storage_path` null atau bukan direktori yang bisa dibaca).
  - `LegacyFiles::import(string $step, LegacyRow $row, string $column, FileRule $rule): ?string` mengembalikan path v2 (`legacy/<sisa path setelah private/>`) atau null. Nilai null/kosong → null tanpa manifest. Selain itu selalu satu baris manifest, dan untuk `missing`/`rejected` satu `Finding` (`MissingFile`/`RejectedFile`, detail `"{$column}: {alasan}"`).
  - `legacyContext()` memakai `new LegacyFiles(<tmp dir per test>, Storage::fake('local'), $report)`; fungsi baru `legacyStorage(): string` mengembalikan root tmp itu supaya test bisa menaruh file.
- Urutan pemeriksaan `import()` (algoritma yang tidak ditentukan test satu per satu):
  1. Path cocok `#\Aprivate/(?:[A-Za-z0-9._-]+/)*[A-Za-z0-9._-]+\z#` dan tidak ada segmen `.` atau `..`, else `rejected`, `'path tidak sah'`.
  2. File tidak ada → `missing`, `'file tidak ditemukan'`.
  3. `realpath()` file tidak diawali `realpath(root).'/'` (symlink keluar) → `rejected`, `'path tidak sah'`.
  4. `$rule->rejection(...)` tidak null → `rejected` dengan alasan itu.
  5. `sha256` sumber, `writeStream` ke disk v2, hitung ulang `sha256` target; beda → lempar `RuntimeException('salinan legacy_files tidak cocok')` (langkah gagal, transaksi di-rollback). Manifest `copied` dengan ukuran + checksum.

- [ ] **Step 1: Tulis test yang gagal**

```php
beforeEach(fn () => $this->report = new MigrationReport);
function files(MigrationReport $r): LegacyFiles { return new LegacyFiles(legacyStorage(), Storage::fake('local'), $r); }
function avatarRow(string $path): LegacyRow { return LegacyRow::of('user_profiles', (object) ['id' => 9, 'avatar_file_path' => $path]); }
function putLegacy(string $path, string $bytes): void { /* mkdir -p + file_put_contents di legacyStorage().'/'.$path */ }

it('copies a referenced avatar under legacy/ and records its checksum', function () {
    putLegacy('private/avatar/9/a.png', $png = pngBytes()); // pngBytes(): gambar 1x1 lewat imagecreatetruecolor/imagepng
    expect(files($this->report)->import('profil', avatarRow('private/avatar/9/a.png'), 'avatar_file_path', new AvatarRule))
        ->toBe('legacy/avatar/9/a.png');
    Storage::disk('local')->assertExists('legacy/avatar/9/a.png');
    expect(DB::table('legacy_files')->first())->status->toBe('copied')->sha256->toBe(hash('sha256', $png));
});
it('reports a missing file and returns null', function () { /* status missing, ids(MissingFile) === [9] */ });
it('rejects traversal and symlinks out of the root without reading them', function (string $path) {
    expect(files($this->report)->import('profil', avatarRow($path), 'avatar_file_path', new AvatarRule))->toBeNull()
        ->and($this->report->findingsOf(FindingCode::RejectedFile)[0]->detail)->toBe('avatar_file_path: path tidak sah');
})->with(['private/avatar/../../.env', '/etc/passwd', 'avatar/9/a.png', 'private/avatar/9/link.png' /* symlink ke file di luar root */]);
it('rejects dangerous or non-image avatars', function (string $name, string $bytes, string $reason) {
    putLegacy("private/avatar/9/{$name}", $bytes);
    expect(files($this->report)->import('profil', avatarRow("private/avatar/9/{$name}"), 'avatar_file_path', new AvatarRule))->toBeNull()
        ->and($this->report->findingsOf(FindingCode::RejectedFile)[0]->detail)->toBe("avatar_file_path: {$reason}");
    Storage::disk('local')->assertMissing("legacy/avatar/9/{$name}");
})->with([
    ['x.php6', '<?php', 'ekstensi tidak diizinkan'],
    ['x.shtml', '<!--#exec-->', 'ekstensi tidak diizinkan'],
    ['tanpa-ekstensi', 'x', 'ekstensi tidak diizinkan'],
    ['x.png', 'bukan gambar', 'isi bukan gambar JPG/PNG'],
    ['besar.jpg', /* jpg valid > 2 MB */ '', 'lebih dari 2 MB'],
]);
it('never puts the path or a value in the report', fn () => /* toMarkdown tidak memuat 'private/avatar' */);

// LegacyMigrateCommandTest
it('fails preparation when the v1 storage path is not configured', function () {
    config(['legacy.storage_path' => null]);
    $this->artisan('legacy:migrate')->assertExitCode(1);
    // laporan memuat '- persiapan: '.InvalidStorageRoot::class
});
```

- [ ] **Step 2: Jalankan → FAIL.** Run: `$PEST tests/Feature/LegacyMigration`
- [ ] **Step 3: Implementasi** sesuai Interfaces. `LegacyMigrator::migrate()` membuat `LegacyFiles::fromConfig($report)` di dalam blok persiapan supaya `InvalidStorageRoot` tercatat sebagai `persiapan` (pakai `MigrationRunner::loadRules`-style pembungkus: tambah `MigrationRunner::prepare(MigrationReport, callable)` atau pindahkan pembuatan ke `loadRules` jadi `prepare`; pilih satu, hindari duplikasi `recorded()`). Test perintah lama menyetel `legacy.storage_path` ke direktori tmp.
- [ ] **Step 4: Jalankan → PASS.**
- [ ] **Step 5: README.** Tambah bagian "File v1": (a) di server v1 `rsync -a --delete <user>@<server-v1>:/path/simpas/storage/app/private/ /path/lokal/storage-v1/private/` (bisa diulang; hari pindah cukup ulang perintah); (b) jalankan runner dengan `-v /path/lokal/storage-v1:/legacy-storage:ro -e LEGACY_STORAGE_PATH=/legacy-storage` (mount `:ro` = sumber file tidak bisa ditulis); (c) file masuk `storage/app/private/legacy/`, manifest di `legacy_files`; (d) salinan storage berisi data pribadi: jangan di dalam repo.
- [ ] **Step 6: Commit** `git commit -m "feat(legacy): salin file v1 dengan manifest SHA-256"`

---

### Task 4: Langkah `organisasi` dan `komponen-rab`

**Files:**
- Create: `app/LegacyMigration/Steps/MigrateOrganizations.php`, `app/LegacyMigration/Steps/MigrateBudgetComponents.php`, `app/LegacyMigration/Exceptions/MissingReferenceData.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateOrganizationsTest.php`, `MigrateBudgetComponentsTest.php`

**Interfaces:**
- Consumes: `MigrationContext` (Task 1, 3).
- Produces:
  - `MissingReferenceData::for(string $table, string $what)`: pesan `"{table}: {what} belum ada; jalankan ReferenceDataSeeder"`.
  - `MigrateOrganizations::NAME = 'organisasi'`. IdMap `faculties → organizations`, `study_programs → organizations`.
  - `MigrateBudgetComponents::NAME = 'komponen-rab'`. IdMap `budget_plan_components → budget_components`.
- Aturan pencocokan (nama di-`trim`, dibandingkan persis):
  - Nama v1 `ITK` (fakultas atau prodi) → satu-satunya organisasi `type = institution`; tidak ada → `MissingReferenceData::for('organizations', 'institusi')`.
  - `faculties` lain → organisasi `type = department` bernama sama; tidak ada → buat `department` di bawah institusi (`is_active = true`, `metadata = {"legacy": {"faculty_id": <id>}}`) + `Finding(CreatedReference)`.
  - `study_programs` lain → `type = study_program` bernama sama; tidak ada → buat di bawah organisasi hasil peta `faculty_id` + `CreatedReference`. Prodi yang cocok tidak dipindah induknya.
  - `budget_plan_components` → `budget_components` bernama sama, else buat dengan `is_active` v1 dan timestamp v1. Tanpa temuan (seeder v2 memang beda nama).

- [ ] **Step 1: Tulis test yang gagal**

```php
beforeEach(function () {
    $this->seed(OrganizationSeeder::class);
    legacyFixture('faculties', 'study_programs');
    legacyInsert('faculties', [['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis'], ['id' => 6, 'nama' => 'ITK']]);
    legacyInsert('study_programs', [
        ['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika'],
        ['id' => 23, 'faculty_id' => 6, 'nama' => 'ITK'],
        ['id' => 26, 'faculty_id' => 2, 'nama' => 'Magister Manajemen Teknologi'],
    ]);
});
it('maps v1 jurusan and prodi onto the seeded tree', function () {
    $context = legacyContext(); app(MigrateOrganizations::class)->run($context);
    $informatika = Organization::where(['type' => 'study_program', 'name' => 'Informatika'])->sole();
    expect($context->ids->require('study_programs', 11, 'organizations'))->toBe($informatika->id)
        ->and($context->ids->require('study_programs', 23, 'organizations'))->toBe(Organization::where('type', 'institution')->sole()->id)
        ->and(Organization::where('type', 'study_program')->where('name', 'Informatika')->count())->toBe(1);
});
it('creates an unmatched prodi under its mapped jurusan and reports it', function () {
    $context = legacyContext(); app(MigrateOrganizations::class)->run($context);
    $mmt = Organization::where('name', 'Magister Manajemen Teknologi')->sole();
    expect($mmt->parent->name)->toBe('Jurusan Teknik Elektro, Informatika, dan Bisnis')
        ->and(ids($context->report, FindingCode::CreatedReference))->toBe([26]);
});
it('stops when the reference seeder has not run', function () {
    Organization::query()->delete();
    expect(fn () => app(MigrateOrganizations::class)->run(legacyContext()))->toThrow(MissingReferenceData::class);
});
it('archives both source tables', fn () => /* legacy_records source_table faculties 2, study_programs 3 */);
// MigrateBudgetComponentsTest: nama sama → id seeder dipakai; nama baru → dibuat dengan is_active v1; IdMap terisi.
```

- [ ] **Step 2: Jalankan → FAIL.** Run: `$PEST tests/Feature/LegacyMigration/Steps`
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan → PASS.**
- [ ] **Step 5: Commit** `git commit -m "feat(legacy): langkah organisasi dan komponen RAB"`

---

### Task 5: Langkah `skema`

**Files:**
- Create: `app/LegacyMigration/Steps/MigrateSchemeCatalog.php`, `app/LegacyMigration/SchemeLimits.php`, `app/LegacyMigration/Exceptions/MissingSchemeLimits.php`, `database/legacy/schemes.php`
- Modify: `app/LegacyMigration/RuleValue.php` (`int(): ?int`)
- Test: `tests/Feature/LegacyMigration/Steps/MigrateSchemeCatalogTest.php`, `tests/Feature/LegacyMigration/SchemeLimitsTest.php`

**Interfaces:**
- Produces:
  - `SchemeLimits::fromFile(string $path): self`; `SchemeLimits::of(array $limits): self` (untuk test); `for(int $v1SchemeId): ?array{max_budget: int, max_members: int, duration_months: int}`. Entri yang salah satu nilainya null = tidak ada. Nilai bukan int positif → `InvalidRule`.
  - `MissingSchemeLimits::for(list<int> $ids)`: pesan `"schemes#7, #10: batas skema aktif belum diisi di database/legacy/schemes.php"`.
  - `MigrateSchemeCatalog::__construct(SchemeLimits $limits)`; `NAME = 'skema'`. IdMap `submission_types → submission_types`, `scheme_types → scheme_types`, `schemes → schemes`.
  - `database/legacy/schemes.php`: `return [ 7 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Program Pengembangan Kewirausahaan (PPK) ... ];` untuk 21 id aktif: 7, 10, 18, 22, 25, 34, 35, 36, 37, 38, 39, 40, 41, 46, 48, 49, 51, 52, 57, 59, 61 (nama dari dump, data acuan, bukan data pribadi). Docblock berkas: `max_budget` rupiah utuh; `max_members` = jumlah anggota tim **aktif** yang dihitung `AddResearchMember::guardCapacity()` (0 berarti tidak dibatasi, `Scheme::memberLimit()`); `duration_months` bulan. Pemilik boleh menulis `max_members => 0`.
- Aturan:
  - `submission_types`, `scheme_types`: cocokkan nama, else buat (`is_active = true`).
  - `schemes`: `code = 'V1-'.$id`, `name` trim, `scheme_type_id`/`submission_type_id` lewat IdMap (null tetap null), `is_active` v1, `rules = null`, timestamp v1. Batas: skema aktif dari `SchemeLimits`, semua yang kosong dikumpulkan lalu `MissingSchemeLimits` dilempar **setelah** semua baris diperiksa. Skema nonaktif: `SchemeLimits` bila ada, else turunan (Keputusan builder 6) dari `submissions` v1 (`MAX(total_dana)`, `MAX(jumlah_anggota)` per `scheme_id`) + `Finding(DerivedValue, 'schemes', $id, 'batas skema diturunkan dari pengajuan v1')`.
  - `scheme_level_of_technology_readinesses` → `scheme_allowed_trls` (`scheme_id`, `trl_id`), rentang dari `level_of_technology_readinesses.tingkat`: `/\A(\d)-(\d)\z/` dengan 1 ≤ a ≤ b ≤ 9 → level a..b, `-` → tidak ada, lain → `Finding(InvalidValue, 'level_of_technology_readinesses', $id, 'tingkat bukan rentang TKT')`. Pasangan ganda dibuang (primary key). TKT 1–9 belum ada → `MissingReferenceData::for('technology_readiness_levels', 'TKT 1-9')`.
  - Arsip: `submission_types`, `scheme_types`, `schemes`, `scheme_level_of_technology_readinesses`, `level_of_technology_readinesses`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('migrates an active scheme with owner limits and a V1 code', function () { /* scheme id 51 aktif, limits [51 => 50_000_000/4/12] → Scheme code 'V1-51', max_budget 50000000, is_active true, submission/scheme type terpetakan */ });
it('stops listing every active scheme without limits', function () {
    // skema aktif 7 dan 10, SchemeLimits::of([])
    expect(fn () => (new MigrateSchemeCatalog(SchemeLimits::of([])))->run(legacyContext()))
        ->toThrow(MissingSchemeLimits::class, 'schemes#7, #10');
});
it('derives limits of an inactive scheme from its v1 submissions and reports it', function () { /* submissions total_dana '15000000.00' & '20000000', jumlah_anggota 3 → max_budget 20000000, max_members 3, duration 12; ids(DerivedValue) === [id] */ });
it('gives an inactive scheme without submissions the minimum limits', function () { /* 1, 1, 12 */ });
it('expands v1 TKT ranges into allowed levels', function () { /* tingkat '4-6' → levels [4,5,6]; '-' → []; '1-9' + '1-3' pada skema sama → 1..9 tanpa ganda */ });
it('reports a TKT range it cannot read', function () { /* tingkat 'x' → InvalidValue */ });
// SchemeLimitsTest: file template (semua null) → for(7) null; nilai 0 atau '5' → InvalidRule; file nyata database/legacy/schemes.php bisa dimuat dan memuat tepat 21 kunci.
```

Catatan: `total_dana` v1 bisa berbentuk desimal (`'15000000.00'`); baca sebagai string, buang `.00`, tolak pecahan bukan nol dengan `InvalidLegacyValue` (bukan float).

- [ ] **Step 2: Jalankan → FAIL.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan → PASS.**
- [ ] **Step 5: Commit** `git commit -m "feat(legacy): langkah katalog skema"`

---

### Task 6: Langkah `pengguna`

**Files:**
- Create: `app/LegacyMigration/Steps/MigrateUsers.php`, `app/LegacyMigration/Steps/RoleWriter.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateUsersTest.php`

**Interfaces:**
- Produces:
  - `RoleWriter::assign(int $userId, string $role): void` (insert `model_has_roles` bila belum ada; role tidak ada → `MissingReferenceData::for('roles', $role)`), `RoleWriter::flush(): void` (lupakan cache permission). Dipakai juga Task 8.
  - `MigrateUsers::NAME = 'pengguna'`; `MigrateUsers::ROLE_MAP = ['Super Admin' => ['admin'], 'Admin' => ['operator'], 'Ketua Jurusan' => ['researcher'], 'Kepala Program Studi' => ['researcher'], 'Penjamin Mutu' => ['researcher'], 'Dosen' => ['researcher'], 'Tenaga Kependidikan' => ['researcher'], 'Dekan' => ['researcher']]`.
  - `MigrateUsers::ARCHIVE_DROP = ['password', 'remember_token', 'last_session_id', 'session_expires_at']`.
  - IdMap `users → users`.
- Aturan per baris (`users` urut id, chunk 500; nama status/peran dibaca dari `user_statuses`/`roles`; nama profil dari `user_profiles` satu kali):
  - `name` = `trim(nama profil)`, else bagian lokal email + `Finding(DerivedValue, 'users', $id, 'nama dari email')`.
  - `email` = `trim`; `password` apa adanya; `remember_token` null; timestamp v1.
  - Status NULL → pendaftar belum verifikasi (Keputusan builder 2) + `Finding(UnverifiedRegistration)`; `Aktif` → aktif; `Diblokir` → `is_active = false`; nama lain → `Finding(InvalidValue, 'users', $id, 'status v1 tidak dikenal')` dan `is_active = false`.
  - `email_verified_at`: nilai v1; kosong dan bukan pendaftar → `CarbonImmutable::now()` yang diambil sekali di awal `run()`.
  - Peran: `ROLE_MAP`; operator ditambah `researcher` bila id profilnya ada di `submissions.user_profile_id` atau `submission_members.user_profile_id`; pendaftar → `researcher`; peran NULL pada akun bukan pendaftar → `Finding(UserWithoutRole)` tanpa peran; nama lain → `Finding(InvalidValue, ..., 'peran v1 tidak dikenal')` tanpa peran.

- [ ] **Step 1: Tulis test yang gagal**

```php
beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    legacyFixture('users', 'user_profiles', 'user_statuses', 'roles', 'submissions', 'submission_members');
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Diblokir']]);
    legacyInsert('roles', [['id' => 1, 'nama' => 'Super Admin'], ['id' => 2, 'nama' => 'Admin'], ['id' => 6, 'nama' => 'Dosen']]);
});
it('logs a migrated user in with the v1 password', function () {
    legacyInsert('users', [['id' => 5, 'email' => 'dosen@itk.test', 'password' => password_hash('lama-rahasia', PASSWORD_BCRYPT), 'user_status_id' => 1, 'role_id' => 6, 'email_verified_at' => '2025-01-19 13:07:17', 'created_at' => '2025-01-19 13:07:17']]);
    legacyInsert('user_profiles', [['id' => 50, 'user_id' => 5, 'nama' => 'Dosen Uji']]);
    app(MigrateUsers::class)->run(legacyContext());
    expect(Auth::attempt(['email' => 'dosen@itk.test', 'password' => 'lama-rahasia']))->toBeTrue()
        ->and(User::sole())->name->toBe('Dosen Uji')->is_active->toBeTrue()
        ->and(User::sole()->getRoleNames()->all())->toBe(['researcher']);
});
it('keeps a blocked user inactive', function () { /* status 2 → is_active false */ });
it('migrates an unverified registrant as a fresh v2 registration', function () { /* status & role NULL, verified NULL → is_active true, email_verified_at null, role researcher, ids(UnverifiedRegistration) === [id] */ });
it('fills a missing verification date for an active account', function () { /* status 1, verified NULL → email_verified_at not null */ });
it('maps admin roles and gives an operator who submitted the researcher role too', function () { /* Super Admin → [admin]; Admin + submissions.user_profile_id = profilnya → [operator, researcher]; Admin tanpa pengajuan → [operator] */ });
it('names a profileless user from the email local part and reports it', function () { /* 'tanpa.profil@itk.test' → 'tanpa.profil', ids(DerivedValue) */ });
it('never archives secrets', function () {
    // satu user, lalu:
    $payload = DB::table('legacy_records')->where('source_table', 'users')->value('payload');
    expect($payload)->not->toContain('$2y$')->not->toContain('password')->not->toContain('remember_token');
});
it('skips a user listed in the rule book', function () { /* RuleBook skip users#5 → no user, ids(SkippedByRule) === [5] */ });
it('fires no model events or notifications', function () {
    Notification::fake(); Event::fake();
    app(MigrationRunner::class)->run([app(MigrateUsers::class)], legacyContext());
    Notification::assertNothingSent(); Event::assertNothingDispatched();
});
```

Catatan untuk `RuleBook` di test: tambah helper `RuleBook::fromArray(array $sections): self` (dipakai `fromFile`) bila belum ada, supaya test tidak menulis berkas.

- [ ] **Step 2: Jalankan → FAIL.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan → PASS.**
- [ ] **Step 5: Commit** `git commit -m "feat(legacy): langkah pengguna dan peran"`

---

### Task 7: Langkah `profil`

**Files:**
- Create: `app/LegacyMigration/Steps/MigrateProfiles.php`, `app/LegacyMigration/Exceptions/DuplicateNidn.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateProfilesTest.php`

**Interfaces:**
- Consumes: IdMap `users → users` (Task 6), `study_programs → organizations` (Task 4), `LegacyFiles` + `AvatarRule` (Task 3).
- Produces:
  - `MigrateProfiles::NAME = 'profil'`; IdMap `user_profiles → user_profiles`.
  - `MigrateProfiles::normalizeNidn(?string $nidn): ?string`: trim; `''`, `'-'`, hanya angka nol → null (M8 butir 1).
  - `DuplicateNidn::for(list<int> $profileIds)`: pesan `"user_profiles#12, #40: NIDN ganda; putuskan di database/legacy/rules.php"`, tanpa nilai.
- Aturan:
  - Profil yang user-nya tidak terpetakan (dilewati di Task 6) → `Finding(SkippedByRule, 'user_profiles', $id, 'pengguna dilewati')`.
  - `organization_id` lewat IdMap `study_programs` (`require`).
  - NIDN: setelah `RuleBook::apply()` dan normalisasi, kumpulkan semua; nilai yang dipakai > 1 profil → `DuplicateNidn` dengan semua id terlibat, dilempar sebelum insert apa pun.
  - `verification_status`: user pendaftar belum verifikasi (`email_verified_at` v2 null dan `is_active`) → `pending`, else `active`. Baca dari tabel `users` v2 lewat id hasil peta.
  - `phone`: trim, `''`/`'-'` → null. `expertise`, `rejection_reason`, `role_id` null. `photo_path` = `$context->files->import(self::NAME, $row, 'avatar_file_path', new AvatarRule)`.
  - Kolom tanpa padanan v2 (SINTA, Scopus, Google Scholar, `kedaireka_id`, NIP, NIPH, pangkat, jabatan, lab, alamat) hanya diarsip (B29 i, desain §6.6).
  - User terpetakan tanpa profil v1 → profil minimal (`user_id`, `verification_status` menurut aturan di atas, lainnya null) + `Finding(UserWithoutProfile, 'users', $v1UserId, 'profil minimal dibuat')`. Tidak dicatat di IdMap (tidak ada id v1-nya).

- [ ] **Step 1: Tulis test yang gagal**

```php
it('treats NIDN placeholders as empty, not as duplicates', function () {
    // tiga profil nidn '-', '', '0000000000' → ketiganya nidn null, tanpa exception
});
it('stops on a real duplicate NIDN naming only the ids', function () {
    // profil 12 dan 40 nidn '0012345678'
    try { app(MigrateProfiles::class)->run($context); } catch (DuplicateNidn $e) {
        expect($e->getMessage())->toContain('user_profiles#12, #40')->not->toContain('0012345678');
    }
    expect(DB::table('user_profiles')->count())->toBe(0);
});
it('lets the rule book clear one side of a duplicate', function () { /* RuleBook fix user_profiles 40 nidn null → profil 12 memegang NIDN, 40 null */ });
it('maps organization, phone and avatar', function () {
    putLegacy('private/avatar/50/a.jpg', jpgBytes());
    // profil study_program_id 11, nomor_telepon ' 0812 ', avatar → organization terpetakan, phone '0812', photo_path 'legacy/avatar/50/a.jpg', verification_status 'active'
});
it('leaves the photo empty and reports a rejected avatar', function () { /* avatar x.php6 → photo_path null, ids(RejectedFile) */ });
it('creates a minimal pending profile for a profileless registrant', function () { /* user pendaftar tanpa profil → profil verification pending, ids(UserWithoutProfile) === [v1 user id] */ });
it('ignores the v0 avatar name left in kedaireka_id', function () { /* kedaireka_id 'foto.png' → tidak ada temuan, payload arsip tetap memuatnya */ });
```

`putLegacy`/`pngBytes`/`jpgBytes` dipindah ke `tests/Support/LegacyFixture.php` di Task 3 supaya dipakai bersama.

- [ ] **Step 2: Jalankan → FAIL.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan → PASS.**
- [ ] **Step 5: Commit** `git commit -m "feat(legacy): langkah profil dan avatar"`

---

### Task 8: Langkah `reviewer`

**Files:**
- Create: `app/LegacyMigration/Steps/MigrateReviewers.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateReviewersTest.php`

**Interfaces:**
- Consumes: IdMap `user_profiles → user_profiles` (Task 7), `RoleWriter` (Task 6).
- Produces: `MigrateReviewers::NAME = 'reviewer'`; satu baris `reviewers` per profil v1 (`user_id`, `reviewer_type = AppointReviewer::TYPE_INTERNAL`, `start_date`, `end_date`, `created_at = min`, `updated_at = max`); IdMap `reviewers → reviewers` untuk **setiap** id baris v1; peran `reviewer_internal` (`AppointReviewer::ROLES`).
- Masa tugas: Keputusan builder 5. Status dibaca dari `reviewer_statuses.nama === 'Aktif'`. `tahun` bukan empat digit → `Finding(InvalidValue, 'reviewers', $id, 'tahun tidak sah')`, baris itu tidak ikut menghitung masa tugas (tetap dipetakan). Profil tanpa satu pun tahun sah → masa tugas dari `created_at` terkecil sampai `updated_at` terbesar (tanggal Makassar) + `DerivedValue`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('merges yearly v1 rows into one reviewer per person', function () {
    // profil 50: (id 1, 2023, Tidak Aktif), (id 2, 2026, Aktif)
    expect(Reviewer::count())->toBe(1)
        ->and(Reviewer::sole())->start_date->toDateString()->toBe('2023-01-01')
        ->and(Reviewer::sole()->end_date->toDateString())->toBe('2026-12-31')
        ->and($context->ids->require('reviewers', 1, 'reviewers'))->toBe(Reviewer::sole()->id)
        ->and($context->ids->require('reviewers', 2, 'reviewers'))->toBe(Reviewer::sole()->id)
        ->and(User::sole()->hasRole('reviewer_internal'))->toBeTrue();
});
it('ends a never-active tenure at its last change and reports it', function () {
    // (2026, Tidak Aktif, updated_at '2026-03-01 02:00:00') → end 2026-03-01, ids(DerivedValue)
});
it('keeps a never-active past tenure inside its year', function () { /* (2021, Tidak Aktif, updated_at 2025) → end 2021-12-31 */ });
it('is assignable today only when active this year', function () {
    // pakai Reviewer::isWithinTenure(): Aktif 2026 → true; Aktif 2024 → false (now dibekukan 2026-11-28)
});
it('reports an unreadable year', function () { /* tahun 'x' → InvalidValue */ });
```

- [ ] **Step 2: Jalankan → FAIL.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan → PASS.**
- [ ] **Step 5: Commit** `git commit -m "feat(legacy): langkah reviewer"`

---

### Task 9: Urutan langkah, uji ujung ke ujung, latihan dump asli, dokumentasi

**Files:**
- Modify: `app/LegacyMigration/StepRegistry.php`, `docker/legacy-migration/README.md`, `docs/plans/2026-11-11-fase-reuse-catatan-bug.md`, `docs/plans/2026-11-23-migrasi-v1-roadmap.md`
- Test: `tests/Feature/LegacyMigration/StepRegistryTest.php`, `tests/Feature/LegacyMigration/IdentityMigrationTest.php`

**Interfaces:**
- Produces: `StepRegistry::steps()` = `[MigrateOrganizations, MigrateBudgetComponents, MigrateSchemeCatalog, MigrateUsers, MigrateProfiles, MigrateReviewers]`, di-resolve dari container (`SchemeLimits` di-bind dari `database_path('legacy/schemes.php')`).

- [ ] **Step 1: Tulis test yang gagal**

```php
// StepRegistryTest
it('lists the identity steps in FK order with unique names', fn () =>
    expect(array_map(fn (Step $s) => $s->name(), app(StepRegistry::class)->steps()))
        ->toBe(['organisasi', 'komponen-rab', 'skema', 'pengguna', 'profil', 'reviewer']));

// IdentityMigrationTest — satu fixture kecil berisi semua tabel yang dibaca, ReferenceDataSeeder, schemes.php lewat bind SchemeLimits::of([...])
it('migrates identity end to end and the old password works', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);
    expect(Auth::attempt(['email' => 'dosen@itk.test', 'password' => 'lama-rahasia']))->toBeTrue();
    // reviewer, profil berorganisasi, avatar tersalin, laporan memuat 'Hitungan sumber dan target' dengan enam langkah
});
it('rejects a blocked v1 account at the v2 login form', function () {
    $this->artisan('legacy:migrate');
    $this->post('/login', ['email' => 'diblokir@itk.test', 'password' => 'lama-rahasia'])->assertSessionHasErrors('email');
});
it('sends an unverified registrant to email verification', function () {
    $this->artisan('legacy:migrate');
    $this->post('/login', ['email' => 'baru@itk.test', 'password' => 'lama-rahasia']);
    $this->get('/dashboard')->assertRedirect(route('verification.notice'));
});
```

Sesuaikan URL login/dasbor dengan route v2 yang ada (`php artisan route:list --name=login`).

- [ ] **Step 2: Jalankan → FAIL**, implementasi `StepRegistry`, jalankan → PASS.

- [ ] **Step 3: Gate penuh**

Cek `free -m` ≥ 3 GB, watchdog menyala, satu per satu:
Run: `env COMPOSER_PROCESS_TIMEOUT=0 composer run quality` (di `simpas-ci:8.4`), lalu `npm run quality`.
Expected: pint, phpstan dua tier, Pest, eslint, prettier, vue-tsc, vitest hijau. Catat jumlah test Pest.

- [ ] **Step 4: Latihan dengan dump asli** (butuh Prasyarat pemilik 1, 2, 4; tanpa 3 pakai direktori kosong)

```bash
docker compose -f docker/legacy-migration/compose.yml start legacy-db
docker exec simpas_postgres createdb -U postgres simpas_migrasi   # bukan simpas_test
R="docker compose -f docker/legacy-migration/compose.yml run --rm --user $(id -u):$(id -g) \
  -e DB_PORT=5433 -e DB_DATABASE=simpas_migrasi -e APP_URL=http://localhost \
  -v /path/storage-v1:/legacy-storage:ro -e LEGACY_STORAGE_PATH=/legacy-storage runner"
$R php artisan migrate --force
$R php artisan db:seed --class=ReferenceDataSeeder --force
$R php artisan legacy:migrate
```

Expected: kode keluar 0; laporan `migrate-*.md` memuat enam langkah dengan hitungan: `users` 592 → 592, `user_profiles` 446 → 446 (+146 minimal), `reviewers` 318 → 190, `faculties` 7, `study_programs` 26, `schemes` 57; `unverified_registration` 32; `rejected_file` ≥ 3 (php6, shtml, tanpa ekstensi). Lalu login di v2 (`php artisan serve` dengan DB `simpas_migrasi`) memakai satu akun nyata milik pemilik dengan password lamanya. Catat durasi.

- [ ] **Step 5: Dokumentasi**

- README: urutan siap target (`migrate` + `ReferenceDataSeeder`, **bukan** `--seed` biasa karena memuat akun dummy), `schemes.php`, Keputusan builder 1–8 dalam satu daftar singkat, cara membaca kode temuan baru.
- Catatan terpusat: B29 → pindahkan butir a–e, h, i ke Selesai dengan commit; sisakan f (format tanggal berpecahan detik: belum ditemukan profil), g (MIG-3), j (heuristik angka di kolom nama: kolom nama tidak bermasalah di profil; tutup atau biarkan, tulis alasannya). M8 → butir 1–3 Selesai. B25 → butir seeder Selesai, sisa layar Konfigurasi TKT tetap terbuka. Tugas pemilik: Prasyarat pemilik 1–3 bila belum. Temuan latihan yang tidak diperbaiki masuk ke sini.
- Roadmap baris MIG-2: fokus riset dan jenis luaran pindah ke MIG-3 (Keputusan builder 9); tandai MIG-2 selesai.

- [ ] **Step 6: Commit**

```bash
git add app/LegacyMigration/StepRegistry.php tests/Feature/LegacyMigration docker/legacy-migration/README.md docs/plans
git commit -m "feat(legacy): urutan langkah identitas dan dokumentasi MIG-2"
```
