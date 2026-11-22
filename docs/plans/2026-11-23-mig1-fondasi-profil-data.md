# MIG-1 Fondasi & Profil Data: Rencana Implementasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fondasi alat migrasi v1 → v2 berdiri, dan `php artisan legacy:profile` menghasilkan laporan kualitas data dari dump v1 asli.

**Architecture:** Kode di `app/LegacyMigration/` (tier strict PHPStan level 10). Sumber v1 dibaca lewat koneksi `legacy` (MariaDB sementara di produksi/latihan, SQLite in-memory di test). Setiap baris sumber dibungkus `LegacyRow` supaya bertipe. Runner menjalankan `Step` berurutan, masing-masing dalam satu transaksi dengan event model mati. Perintah artisan di `app/Console/Commands/` tipis, hanya meneruskan ke kelas di `app/LegacyMigration/`.

**Tech Stack:** Laravel 13, PHP 8.4, PostgreSQL (target), MariaDB 10.11 (sumber), SQLite (fixture test), Pest.

**Spec:** [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) · Peta: [`2026-11-23-migrasi-v1-roadmap.md`](2026-11-23-migrasi-v1-roadmap.md)

## Global Constraints

- Sumber v1 **hanya dibaca**. Tidak ada satu pun tulis ke koneksi `legacy`.
- Logika di `app/LegacyMigration/`. `app/Console/Commands/*` hanya parsing opsi + memanggil kelas. Jangan menambah pengecualian di `phpstan-strict.neon`.
- Tanpa `@phpstan-ignore`, baseline, `assert()`, inline `@var`, cast pembungkam, atau pelebaran tipe. Nilai dari baris sumber hanya dibaca lewat `LegacyRow`.
- Tanpa cabang `app()->environment('testing')`.
- **Tanpa data pribadi** di repo, laporan, log, atau pesan exception. Laporan memuat nama tabel, id, kode temuan, dan nama kolom, tidak pernah nilai sumber (email, nama, NIDN, telepon, isi file).
- Dump dan folder storage v1 tidak pernah di-commit (`/database/*.sql` sudah di-`.gitignore`).
- Migrasi tidak memicu event, observer, atau notifikasi (desain §6.1).
- `legacy:migrate` menolak jalan bila database target tidak kosong: `legacy_id_maps` atau `form_submissions` punya baris (desain §6.1).
- Zona waktu: kolom timestamp yang diisi Laravel v1 (`created_at`, `updated_at`, `email_verified_at`, dsb.) tersimpan dalam **UTC** (`APP_TIMEZONE=UTC` di v1; histogram jam `submissions.created_at` terkumpul di 02–10 UTC = jam kerja WITA). Kolom jadwal yang diketik admin (`submission_periods.open_time`, `close_time`, `last_progress_time`) adalah **jam dinding Asia/Makassar**. v2 berjalan di `Asia/Makassar`.
- Pesan perintah artisan dalam bahasa Indonesia, mengikuti gaya `PruneExpiredExports`.
- Commit: subjek satu baris pendek, tanpa trailer `Co-Authored-By`.
- Sebelum menjalankan phpstan/pest/vitest: `free -m` harus menunjukkan ≥ 3 GB available (WSL pernah crash karena OOM).
- Pest dijalankan di container (PHP host bukan 8.4). Notasi `$PEST` di rencana ini berarti:
  ```bash
  docker run --rm --network host -v "$PWD":/app -w /app -u "$(id -u):$(id -g)" \
    -e DB_PORT=5433 -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" \
    -e APP_URL=http://localhost simpas-ci:8.4 ./vendor/bin/pest
  ```
  Docker Desktop harus menyala (image `simpas-ci:8.4` hanya ada di sana). Database test = database dev pemilik (`simpas_test`), jadi Pest menghapus data dev. Setelah gate, tawarkan `migrate:fresh --seed` + `db:seed --class=EndToEndFlowSeeder` ke pemilik.

## Review Focus

1. **Tanggal nol MariaDB.** Dump memakai `NO_AUTO_VALUE_ON_ZERO` dan bisa memuat `'0000-00-00 00:00:00'`. Seharusnya terbaca sebagai `null`, bukan error parse atau tahun -1. Dipaku di Task 1.
2. **Tipe angka berbeda per driver.** MariaDB lewat PDO mengembalikan angka sebagai string (`"12"`), SQLite sebagai int. `LegacyRow::int()` harus menerima keduanya, dan menolak `"abc"` dengan pesan yang menyebut tabel, kolom, dan id (bukan nilainya). Dipaku di Task 1.
3. **Email beda huruf / spasi.** `"Dosen@itk.ac.id "` dan `"dosen@itk.ac.id"` adalah orang yang sama dan harus ketahuan sebagai ganda. Dipaku di Task 6.
4. **NIDN placeholder.** v1 mengisi NIDN kosong dengan `"-"`, `""`, atau `"0"`. Nilai itu kosong, bukan ganda. Dipaku di Task 6.
5. **Data pribadi bocor ke laporan.** Laporan temuan email ganda tidak boleh memuat email-nya. Dipaku di Task 6.

---

## File Structure

| File | Tanggung jawab |
| --- | --- |
| `config/database.php` (ubah) | Koneksi `legacy` (driver `mariadb`, env `LEGACY_DB_*`) |
| `.env.example` (ubah) | Contoh `LEGACY_DB_*` |
| `app/LegacyMigration/LegacySource.php` | Pintu baca koneksi `legacy` |
| `app/LegacyMigration/LegacyRow.php` | Pembungkus baris sumber bertipe |
| `app/LegacyMigration/LegacyTables.php` | Daftar tabel teknis v1 yang tidak dimigrasikan |
| `app/LegacyMigration/Exceptions/*.php` | `InvalidLegacyValue`, `MissingMapping`, `TargetNotEmpty`, `InvalidRule` |
| `database/migrations/2026_11_23_100000_create_legacy_migration_tables.php` | `legacy_id_maps`, `legacy_records` |
| `app/LegacyMigration/IdMap.php` | Catat dan cari pemetaan id |
| `app/LegacyMigration/ArchiveWriter.php` | Simpan baris mentah ke `legacy_records` |
| `app/LegacyMigration/RuleBook.php` + `database/legacy/rules.php` | Keputusan per temuan (lewati / perbaiki kolom bergeser) |
| `app/LegacyMigration/Report/{FindingCode,Finding,MigrationReport}.php` | Temuan, hitungan, render Markdown/JSON |
| `app/LegacyMigration/{Step,MigrationContext,MigrationRunner,StepRegistry}.php` | Pipeline langkah |
| `app/LegacyMigration/Profile/{ProfileCheck,DataProfiler}.php` + `Profile/Checks/*.php` | Pemeriksaan profil data |
| `app/Console/Commands/{LegacyMigrate,LegacyProfile}.php` | Perintah tipis |
| `docker/legacy-migration/{Dockerfile,compose.yml}` | MariaDB sementara + runner PHP dengan `pdo_mysql` |
| `scripts/legacy/extract-columns.py` | Membangkitkan daftar kolom fixture dari dump |
| `tests/Fixtures/legacy/columns.php` | Daftar kolom per tabel v1 (hanya nama kolom) |
| `tests/Support/LegacyFixture.php` | Koneksi `legacy` → SQLite memory, buat tabel, isi baris |
| `tests/Feature/LegacyMigration/*Test.php` | Test |
| `docs/adr/0020-migrasi-v1-menulis-keadaan-akhir.md` | ADR 0020 (desain §7) |

---

### Task 1: Koneksi `legacy`, `LegacyRow`, dan harness fixture

**Files:**
- Modify: `config/database.php` (tambah koneksi setelah `mariadb`), `.env.example`
- Create: `app/LegacyMigration/LegacySource.php`, `app/LegacyMigration/LegacyRow.php`, `app/LegacyMigration/LegacyTables.php`, `app/LegacyMigration/Exceptions/InvalidLegacyValue.php`
- Create: `scripts/legacy/extract-columns.py`, `tests/Fixtures/legacy/columns.php`, `tests/Support/LegacyFixture.php`
- Test: `tests/Feature/LegacyMigration/LegacyRowTest.php`, `tests/Feature/LegacyMigration/LegacySourceTest.php`

**Interfaces:**
- Produces:
  - `LegacySource::CONNECTION = 'legacy'`; `__construct(\Illuminate\Database\DatabaseManager $db)`; `table(string $table): \Illuminate\Database\Query\Builder`; `count(string $table): int`; `tables(): list<string>` (nama tabel tanpa skema, dari `Schema::connection('legacy')->getTables()` kunci `name`); `columns(string $table): list<string>`.
  - `LegacyRow::of(string $table, object $row): self`; `table(): string`; `id(): int`; `has(string $column): bool`; `int(string $c): int`; `nullableInt(string $c): ?int`; `string(string $c): string`; `nullableString(string $c): ?string`; `bool(string $c): bool`; `utcDateTime(string $c): ?CarbonImmutable` (baca sebagai UTC, kembalikan di zona aplikasi); `localDateTime(string $c): ?CarbonImmutable` (baca sebagai `Asia/Makassar`); `toArray(): array<string, scalar|null>`.
  - `LegacyTables::TECHNICAL = ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens', 'migrations']`.
  - `InvalidLegacyValue` (extends `RuntimeException`): pesan `"{table}#{id}.{column}: {alasan}"`, tanpa nilai.
  - `tests/Support/LegacyFixture.php` (fungsi global, dimuat dari `tests/Pest.php`): `legacyFixture(string ...$tables): void` mengarahkan koneksi `legacy` ke SQLite `:memory:` (`config([...])` + `DB::purge('legacy')`) lalu membuat tabel dari `columns.php` (kolom `id` = `INTEGER PRIMARY KEY`, kolom lain tanpa tipe); `legacyInsert(string $table, array $rows): void` mengisi kolom yang tidak disebut dengan `null`.

- [ ] **Step 1: Tulis `scripts/legacy/extract-columns.py` dan bangkitkan fixture**

Skrip membaca path dump dari argumen, mengambil setiap blok `CREATE TABLE \`x\` (...)`, dan menulis ke stdout satu berkas PHP `return ['tabel' => ['kolom', ...], ...];` berurutan sesuai dump. Hanya nama tabel dan kolom, tanpa baris data.

Run: `python3 -I scripts/legacy/extract-columns.py ../evolusi-simpas/database/existing/simpas.sql > tests/Fixtures/legacy/columns.php && grep -c "=> \[" tests/Fixtures/legacy/columns.php`
Expected: `82` (jumlah `CREATE TABLE` di dump)

- [ ] **Step 2: Tulis test yang gagal**

`LegacyRowTest`:
```php
it('reads numeric strings from MariaDB and ints from SQLite alike', function () {
    $row = LegacyRow::of('users', (object) ['id' => '7', 'role_id' => '6', 'user_status_id' => 1]);
    expect($row->id())->toBe(7)->and($row->int('role_id'))->toBe(6)->and($row->int('user_status_id'))->toBe(1);
});
it('rejects a non-numeric int without echoing the value', function () {
    $row = LegacyRow::of('users', (object) ['id' => 7, 'role_id' => 'rahasia']);
    expect(fn () => $row->int('role_id'))->toThrow(InvalidLegacyValue::class, 'users#7.role_id');
    try { $row->int('role_id'); } catch (InvalidLegacyValue $e) { expect($e->getMessage())->not->toContain('rahasia'); }
});
it('treats empty strings as null for nullable ints', fn () =>
    expect(LegacyRow::of('t', (object) ['id' => 1, 'x' => ''])->nullableInt('x'))->toBeNull());
it('treats MariaDB zero dates as null', function (string $zero) {
    expect(LegacyRow::of('t', (object) ['id' => 1, 'd' => $zero])->utcDateTime('d'))->toBeNull();
})->with(['0000-00-00 00:00:00', '0000-00-00']);
it('reads Laravel timestamps as UTC', function () {
    $d = LegacyRow::of('t', (object) ['id' => 1, 'd' => '2024-02-20 04:11:55'])->utcDateTime('d');
    expect($d->timezoneName)->toBe('Asia/Makassar')->and($d->format('Y-m-d H:i'))->toBe('2024-02-20 12:11');
});
it('reads admin-typed schedule columns as Makassar wall time', function () {
    $d = LegacyRow::of('submission_periods', (object) ['id' => 27, 'open_time' => '2026-04-15 07:30:00'])->localDateTime('open_time');
    expect($d->format('Y-m-d H:i e'))->toBe('2026-04-15 07:30 Asia/Makassar');
});
it('fails loudly on a missing column', fn () =>
    expect(fn () => LegacyRow::of('t', (object) ['id' => 1])->string('nope'))->toThrow(InvalidLegacyValue::class, 't#1.nope'));
```

`LegacySourceTest`:
```php
it('reads legacy tables through the legacy connection', function () {
    legacyFixture('users');
    legacyInsert('users', [['id' => 1, 'email' => 'a@itk.ac.id', 'password' => 'x']]);
    $source = app(LegacySource::class);
    expect($source->count('users'))->toBe(1)
        ->and($source->tables())->toBe(['users'])
        ->and($source->columns('users'))->toContain('email', 'role_id');
});
```

- [ ] **Step 3: Jalankan dan pastikan gagal**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: FAIL, class `App\LegacyMigration\LegacyRow` tidak ditemukan

- [ ] **Step 4: Implementasi**

Koneksi `legacy` di `config/database.php`: driver `mariadb`, `host`/`port`/`database`/`username`/`password` dari `LEGACY_DB_HOST` (`127.0.0.1`), `LEGACY_DB_PORT` (`33061`), `LEGACY_DB_DATABASE` (`simpas_v1`), `LEGACY_DB_USERNAME` (`root`), `LEGACY_DB_PASSWORD` (`''`), charset `utf8mb4`, collation `utf8mb4_unicode_ci`, `timezone` `'+00:00'`, `strict` `false` (sumber hanya dibaca, dan dump memakai tanggal nol). Tambahkan blok yang sama, dikomentari, di `.env.example`. Muat `tests/Support/LegacyFixture.php` dari `tests/Pest.php` dengan `require_once`, mengikuti cara `tests/Support/fixtures.php` dimuat.

- [ ] **Step 5: Jalankan dan pastikan lolos**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: PASS (8 test)

- [ ] **Step 6: Commit** (sekaligus dokumen desain dan rencana, yang belum pernah di-commit)

```bash
git add config/database.php .env.example app/LegacyMigration scripts/legacy tests/Fixtures/legacy tests/Support/LegacyFixture.php tests/Pest.php tests/Feature/LegacyMigration docs/design/2026-11-22-migrasi-data-v1-design.md docs/plans/2026-11-23-migrasi-v1-roadmap.md docs/plans/2026-11-23-mig1-fondasi-profil-data.md docs/plans/2026-11-11-fase-reuse-catatan-bug.md
git commit -m "feat(legacy): koneksi sumber v1 dan LegacyRow"
```

---

### Task 2: Lingkungan MariaDB sementara dan runner

**Files:**
- Create: `docker/legacy-migration/Dockerfile`, `docker/legacy-migration/compose.yml`, `docker/legacy-migration/README.md`

**Interfaces:**
- Produces: service `legacy-db` (image `mariadb:10.11`, port `127.0.0.1:33061:3306`, database `simpas_v1`, `MARIADB_ROOT_PASSWORD` dari env `LEGACY_DB_PASSWORD`, dump di-mount read-only dari env `LEGACY_DUMP` ke `/docker-entrypoint-initdb.d/simpas.sql`, volume bernama `legacy-db-data`); service `runner` (dibangun dari Dockerfile, `network_mode: host`, repo di-mount ke `/app`, `working_dir: /app`).
- Dockerfile: `FROM php:8.4-cli`, ekstensi sama dengan `docker/staging/Dockerfile` (`pdo pdo_pgsql mbstring exif pcntl bcmath gd zip`, GD dengan JPEG/freetype) **ditambah `pdo_mysql`**. Image ini hanya untuk migrasi; image produksi dan staging tidak diubah (desain §6.1).

- [ ] **Step 1: Tulis tiga berkas di atas.** README berisi: cara menyalakan (`LEGACY_DUMP=... LEGACY_DB_PASSWORD=... docker compose -f docker/legacy-migration/compose.yml up -d legacy-db`), bahwa container hanya terikat ke `127.0.0.1`, dan cara membuang semuanya (`down -v`) sesudah migrasi (desain §6.9).

- [ ] **Step 2: Nyalakan dengan dump asli dan tunggu restore selesai**

Run: `LEGACY_DUMP=$PWD/../evolusi-simpas/database/existing/simpas.sql LEGACY_DB_PASSWORD=legacy docker compose -f docker/legacy-migration/compose.yml up -d legacy-db && docker compose -f docker/legacy-migration/compose.yml logs -f legacy-db` (hentikan setelah muncul `ready for connections` kedua)
Lalu: `docker compose -f docker/legacy-migration/compose.yml exec legacy-db mariadb -uroot -plegacy simpas_v1 -N -e "select (select count(*) from users), (select count(*) from submissions)"`
Expected: `592	2173`

- [ ] **Step 3: Pastikan runner punya kedua driver**

Run: `docker compose -f docker/legacy-migration/compose.yml run --rm runner php -m | grep -E "pdo_(mysql|pgsql)"`
Expected: dua baris, `pdo_mysql` dan `pdo_pgsql`

- [ ] **Step 4: Commit**

```bash
git add docker/legacy-migration
git commit -m "build(legacy): MariaDB sementara dan runner migrasi"
```

---

### Task 3: `legacy_id_maps`, `legacy_records`, `IdMap`, `ArchiveWriter`

**Files:**
- Create: `database/migrations/2026_11_23_100000_create_legacy_migration_tables.php`
- Create: `app/LegacyMigration/IdMap.php`, `app/LegacyMigration/ArchiveWriter.php`, `app/LegacyMigration/Exceptions/MissingMapping.php`
- Test: `tests/Feature/LegacyMigration/IdMapTest.php`, `tests/Feature/LegacyMigration/ArchiveWriterTest.php`

**Interfaces:**
- Consumes: `LegacyRow` (Task 1).
- Produces:
  - Tabel `legacy_id_maps`: `id`, `source_table` string(64), `source_id` unsignedBigInteger, `target_table` string(64), `target_id` unsignedBigInteger, `created_at`; unique `(source_table, source_id, target_table)`; index `(target_table, target_id)`.
  - Tabel `legacy_records`: `id`, `source_table` string(64), `source_id` unsignedBigInteger, `payload` jsonb; unique `(source_table, source_id)`.
  - `IdMap::record(string $sourceTable, int $sourceId, string $targetTable, int $targetId): void`; `recordMany(string $sourceTable, string $targetTable, array<int, int> $sourceToTarget): void` (insert bertumpuk, 500 per batch); `find(string $sourceTable, int $sourceId, string $targetTable): ?int`; `require(string $sourceTable, int $sourceId, string $targetTable): int` (melempar `MissingMapping`). Pencarian di-cache di memori per pasangan `(sourceTable, targetTable)`, dimuat sekali saat pertama dicari. Mencatat pasangan yang sama dua kali adalah bug dan dibiarkan gagal di unique index.
  - `MissingMapping` (extends `RuntimeException`): pesan `"{sourceTable}#{sourceId} belum dipetakan ke {targetTable}"`.
  - `ArchiveWriter::archive(string $sourceTable, iterable<LegacyRow> $rows, list<string> $dropColumns = []): int` mengembalikan jumlah baris tersimpan; insert bertumpuk 500 per batch.

- [ ] **Step 1: Tulis test yang gagal**

`IdMapTest`:
```php
it('finds what it recorded', function () {
    $map = app(IdMap::class);
    $map->record('submissions', 1016, 'form_submissions', 5);
    $map->recordMany('users', 'users', [2 => 40, 3 => 41]);
    expect($map->find('submissions', 1016, 'form_submissions'))->toBe(5)
        ->and($map->require('users', 3, 'users'))->toBe(41)
        ->and($map->find('users', 99, 'users'))->toBeNull();
});
it('names the missing source row', fn () =>
    expect(fn () => app(IdMap::class)->require('user_profiles', 2, 'user_profiles'))
        ->toThrow(MissingMapping::class, 'user_profiles#2 belum dipetakan ke user_profiles'));
it('sees rows recorded after its cache was loaded', function () {
    $map = app(IdMap::class);
    $map->find('users', 1, 'users');
    $map->record('users', 1, 'users', 9);
    expect($map->find('users', 1, 'users'))->toBe(9);
});
```

`ArchiveWriterTest`:
```php
it('archives raw rows without the dropped columns', function () {
    $rows = [LegacyRow::of('user_activity_logs', (object) ['id' => 1, 'user_id' => 2, 'url' => '/x', 'request_payload' => '{"password":"p"}', 'response_body' => 'b', 'note' => null])];
    expect(app(ArchiveWriter::class)->archive('user_activity_logs', $rows, ['request_payload', 'response_body']))->toBe(1);
    $payload = json_decode(DB::table('legacy_records')->value('payload'), true);
    expect($payload)->toBe(['id' => 1, 'user_id' => 2, 'url' => '/x', 'note' => null]);
});
```

- [ ] **Step 2: Jalankan dan pastikan gagal**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: FAIL, tabel `legacy_id_maps` tidak ada

- [ ] **Step 3: Implementasi migration, `IdMap`, `ArchiveWriter`, `MissingMapping`**

- [ ] **Step 4: Jalankan dan pastikan lolos**

Run: `$PEST tests/Feature/LegacyMigration tests/Feature/ModelSchemaDriftTest.php`
Expected: PASS (`ModelSchemaDriftTest` hanya memeriksa model → tabel, jadi dua tabel tanpa model ini tidak memengaruhinya)

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_11_23_100000_create_legacy_migration_tables.php app/LegacyMigration tests/Feature/LegacyMigration
git commit -m "feat(legacy): peta id dan arsip baris mentah"
```

---

### Task 4: `RuleBook`

**Files:**
- Create: `app/LegacyMigration/RuleBook.php`, `app/LegacyMigration/Exceptions/InvalidRule.php`, `database/legacy/rules.php`
- Test: `tests/Feature/LegacyMigration/RuleBookTest.php`

**Interfaces:**
- Consumes: `LegacyRow` (Task 1).
- Produces:
  - Format `database/legacy/rules.php`: `return ['skip' => ['tabel' => [id => 'alasan tanpa data pribadi']], 'fix' => ['tabel' => [id => ['kolom_tujuan' => ['from' => 'kolom_asal'] | null]]]];`. **Perbaikan hanya boleh memindah nilai dari kolom lain atau mengosongkan kolom.** Nilai literal ditolak, supaya berkas yang ikut repo ini tidak pernah memuat data pribadi. Data yang tidak bisa diperbaiki dengan cara itu dilewati dan dilaporkan. Semua `from` dibaca dari baris **asli**, sehingga dua kolom bisa saling tukar. Berkas awal: `['skip' => [], 'fix' => []]`.
  - `RuleBook::fromFile(string $path): self` (memvalidasi seluruh berkas saat dimuat); `RuleBook::empty(): self`; `skipReason(string $table, int $id): ?string`; `apply(LegacyRow $row): LegacyRow` (salinan baru, baris asli tidak diubah).
  - `InvalidRule` (extends `RuntimeException`): menyebut tabel, id, dan kolom.

- [ ] **Step 1: Tulis test yang gagal**

```php
function rules(array $data): RuleBook {
    $path = tempnam(sys_get_temp_dir(), 'rules').'.php';
    file_put_contents($path, '<?php return '.var_export($data, true).';');
    return RuleBook::fromFile($path);
}
it('moves a shifted value and clears its old column', function () {
    $book = rules(['skip' => [], 'fix' => ['user_profiles' => [2 => ['avatar_file_path' => ['from' => 'kedaireka_id'], 'kedaireka_id' => null]]]]);
    $fixed = $book->apply(LegacyRow::of('user_profiles', (object) ['id' => 2, 'kedaireka_id' => 'a.png', 'avatar_file_path' => null]));
    expect($fixed->nullableString('avatar_file_path'))->toBe('a.png')->and($fixed->nullableString('kedaireka_id'))->toBeNull();
});
it('swaps two columns using the original values', function () {
    $book = rules(['skip' => [], 'fix' => ['t' => [1 => ['a' => ['from' => 'b'], 'b' => ['from' => 'a']]]]]);
    $fixed = $book->apply(LegacyRow::of('t', (object) ['id' => 1, 'a' => 'x', 'b' => 'y']));
    expect([$fixed->string('a'), $fixed->string('b')])->toBe(['y', 'x']);
});
it('leaves rows without rules untouched', function () {
    $row = LegacyRow::of('t', (object) ['id' => 5, 'a' => 'x']);
    expect(RuleBook::empty()->apply($row)->toArray())->toBe($row->toArray());
});
it('reports why a row is skipped', fn () =>
    expect(rules(['skip' => ['users' => [31 => 'akun uji v1']], 'fix' => []])->skipReason('users', 31))->toBe('akun uji v1'));
it('rejects literal values so the rule file never carries personal data', fn () =>
    expect(fn () => rules(['skip' => [], 'fix' => ['user_profiles' => [2 => ['nomor_telepon' => '0812']]]]))
        ->toThrow(InvalidRule::class, 'user_profiles#2.nomor_telepon'));
it('rejects a fix that reads a column the row does not have', function () {
    $book = rules(['skip' => [], 'fix' => ['t' => [1 => ['a' => ['from' => 'zzz']]]]]);
    expect(fn () => $book->apply(LegacyRow::of('t', (object) ['id' => 1, 'a' => 'x'])))->toThrow(InvalidRule::class, 't#1.zzz');
});
```

- [ ] **Step 2: Jalankan dan pastikan gagal**

Run: `$PEST tests/Feature/LegacyMigration/RuleBookTest.php`
Expected: FAIL, kelas `RuleBook` tidak ditemukan

- [ ] **Step 3: Implementasi `RuleBook`, `InvalidRule`, dan `database/legacy/rules.php` awal**

- [ ] **Step 4: Jalankan dan pastikan lolos**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/LegacyMigration database/legacy tests/Feature/LegacyMigration
git commit -m "feat(legacy): berkas aturan tanpa data pribadi"
```

---

### Task 5: Laporan, runner, `legacy:migrate`, ADR 0020

**Files:**
- Create: `app/LegacyMigration/Report/FindingCode.php`, `app/LegacyMigration/Report/Finding.php`, `app/LegacyMigration/Report/MigrationReport.php`
- Create: `app/LegacyMigration/Step.php`, `app/LegacyMigration/MigrationContext.php`, `app/LegacyMigration/MigrationRunner.php`, `app/LegacyMigration/StepRegistry.php`, `app/LegacyMigration/Exceptions/TargetNotEmpty.php`
- Create: `app/Console/Commands/LegacyMigrate.php`
- Create: `docs/adr/0020-migrasi-v1-menulis-keadaan-akhir.md`; Modify: `docs/adr/README.md` (daftar ADR)
- Test: `tests/Feature/LegacyMigration/MigrationRunnerTest.php`, `tests/Feature/LegacyMigration/MigrationReportTest.php`

**Interfaces:**
- Consumes: `LegacySource`, `IdMap`, `ArchiveWriter` (Task 1, 3); `RuleBook::empty()` (Task 4).
- Produces:
  - `enum FindingCode: string`, kasus MIG-1: `OrphanReference = 'orphan_reference'`, `DuplicateEmail = 'duplicate_email'`, `InvalidEmail = 'invalid_email'`, `UserWithoutProfile = 'user_without_profile'`, `UserWithoutRole = 'user_without_role'`, `MissingNidn = 'missing_nidn'`, `DuplicateNidn = 'duplicate_nidn'`, `ShiftedColumn = 'shifted_column'`, `UnknownStatus = 'unknown_status'`, `ActiveSubmissionConflict = 'active_submission_conflict'`, `SkippedByRule = 'skipped_by_rule'`. Method `label(): string` (judul bagian laporan dalam bahasa Indonesia). Rencana berikutnya menambah kasus.
  - `final readonly class Finding(string $step, FindingCode $code, string $sourceTable, ?int $sourceId, string $detail)`. `$detail` hanya boleh memuat nama kolom/tabel/angka hitungan, tidak pernah nilai sumber.
  - `MigrationReport::add(Finding $f): void`; `count(string $step, string $sourceTable, int $sourceRows, string $targetTable, int $targetRows): void`; `fail(string $step, string $message): void`; `findings(): list<Finding>`; `findingsOf(FindingCode $code): list<Finding>`; `toMarkdown(): string` (ringkasan jumlah per kode, tabel hitungan sumber vs target, lalu satu bagian per kode berisi `tabel#id: detail`); `toJson(): string`.
  - `interface Step { public function name(): string; public function run(MigrationContext $context): void; }`
  - `final readonly class MigrationContext(LegacySource $source, IdMap $ids, ArchiveWriter $archive, MigrationReport $report, RuleBook $rules)`.
  - `MigrationRunner::run(list<Step> $steps, MigrationContext $context, ?string $until = null): MigrationReport`. Urutan kerja: tolak dengan `TargetNotEmpty` bila `legacy_id_maps` atau `form_submissions` punya baris; jalankan tiap langkah di dalam `DB::transaction()` dan `Model::withoutEvents()`; berhenti setelah langkah bernama `$until`; bila langkah melempar exception, catat `fail()` lalu lempar ulang.
  - `StepRegistry::steps(): list<Step>`: di MIG-1 mengembalikan `[]`; MIG-2 dst. mengisinya.
  - `legacy:migrate {--until=} {--report=}`: membuat context dari container, menjalankan runner, lalu **selalu** (juga saat gagal) menulis `toMarkdown()` dan `toJson()` ke disk `local` di `legacy-migration/migrate-{Ymd-His}.md|json` atau ke path `--report`. Mencetak path laporan. Kode keluar `0` bila sukses, `1` bila gagal.

- [ ] **Step 1: Tulis test yang gagal**

`MigrationRunnerTest`, dengan langkah palsu yang didefinisikan di berkas test sebagai kelas anonim `Step`:
```php
it('runs steps in order and stops after --until', function () {
    $ran = [];
    $steps = [fakeStep('satu', $ran), fakeStep('dua', $ran), fakeStep('tiga', $ran)];
    app(MigrationRunner::class)->run($steps, legacyContext(), until: 'dua');
    expect($ran)->toBe(['satu', 'dua']);
});
it('refuses a target that already holds migrated rows', function () {
    app(IdMap::class)->record('users', 1, 'users', 1);
    expect(fn () => app(MigrationRunner::class)->run([], legacyContext()))->toThrow(TargetNotEmpty::class);
});
it('refuses a target that already holds submissions', function () {
    FormSubmission::factory()->create();
    expect(fn () => app(MigrationRunner::class)->run([], legacyContext()))->toThrow(TargetNotEmpty::class);
});
it('rolls back the failing step and records the failure', function () {
    $step = new class implements Step {
        public function name(): string { return 'rusak'; }
        public function run(MigrationContext $c): void { $c->ids->record('users', 1, 'users', 1); throw new RuntimeException('boom'); }
    };
    $context = legacyContext();
    expect(fn () => app(MigrationRunner::class)->run([$step], $context))->toThrow(RuntimeException::class, 'boom');
    expect(DB::table('legacy_id_maps')->count())->toBe(0)
        ->and($context->report->toMarkdown())->toContain('rusak');
});
it('fires no model events while a step runs', function () {
    $fired = false;
    User::created(function () use (&$fired) { $fired = true; });
    $step = new class implements Step {
        public function name(): string { return 'user'; }
        public function run(MigrationContext $c): void { User::factory()->create(); }
    };
    app(MigrationRunner::class)->run([$step], legacyContext());
    expect($fired)->toBeFalse();
});
```
`fakeStep(string $name, array &$ran): Step` dan `legacyContext(): MigrationContext` (context baru dengan `MigrationReport` kosong dan `RuleBook::empty()`) ditaruh di `tests/Support/LegacyFixture.php`. Kalau factory `FormSubmission` butuh relasi yang berat, ganti dengan insert minimal lewat factory yang sudah dipakai test lain (lihat `tests/Support/fixtures.php`).

`MigrationReportTest`:
```php
it('groups findings by code and shows source vs target counts', function () {
    $r = new MigrationReport;
    $r->add(new Finding('profil', FindingCode::UserWithoutRole, 'users', 31, 'role_id kosong'));
    $r->count('identitas', 'users', 592, 'users', 590);
    $md = $r->toMarkdown();
    expect($md)->toContain('users#31: role_id kosong')->toContain('592')->toContain('590')
        ->and(json_decode($r->toJson(), true)['findings'][0]['code'])->toBe('user_without_role');
});
```

- [ ] **Step 2: Jalankan dan pastikan gagal**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: FAIL, kelas `MigrationRunner` tidak ditemukan

- [ ] **Step 3: Implementasi kelas di atas dan perintah `legacy:migrate`**

- [ ] **Step 4: Tulis ADR 0020** dengan format ADR 0019 (Status Diterima, Tanggal 2026-11-23, tautan ke desain dan peta rencana). Isinya mengikuti desain §7:
  - pengecualian `transitionTo()` hanya untuk `app/LegacyMigration/`;
  - event model dimatikan;
  - pengecualian ADR 0017 di pemeriksa invarian untuk pengajuan yang sudah diputus di v1;
  - pengecualian BR-SM-01 lewat `form_submissions.legacy_id` dan syarat `legacy_id IS NULL` di index (dibangun di MIG-3);
  - alternatif yang ditolak: putar ulang (B) dan campuran (C).

  Tambahkan baris 0020 di `docs/adr/README.md`.

- [ ] **Step 5: Jalankan dan pastikan lolos**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/LegacyMigration app/Console/Commands/LegacyMigrate.php tests/Feature/LegacyMigration tests/Support/LegacyFixture.php docs/adr
git commit -m "feat(legacy): runner, laporan, dan ADR 0020"
```

---

### Task 6: Profil data dan `legacy:profile`

**Files:**
- Create: `app/LegacyMigration/Profile/ProfileCheck.php`, `app/LegacyMigration/Profile/DataProfiler.php`
- Create: `app/LegacyMigration/Profile/Checks/{OrphanReferences,DuplicateEmails,InvalidEmails,UsersWithoutProfileOrRole,NidnQuality,ShiftedColumns,SubmissionStatuses,ActiveSubmissionConflicts}.php`
- Create: `app/Console/Commands/LegacyProfile.php`
- Test: `tests/Feature/LegacyMigration/Profile/*Test.php` (satu berkas per check)

**Interfaces:**
- Consumes: `LegacySource`, `LegacyRow`, `MigrationReport`, `Finding`, `FindingCode`, `LegacyTables::TECHNICAL`.
- Produces:
  - `interface ProfileCheck { public function run(LegacySource $source, MigrationReport $report): void; }`. Semua temuan memakai `step = 'profil'`.
  - `DataProfiler::CHECKS` (daftar `class-string<ProfileCheck>` berurutan seperti daftar file di atas); `DataProfiler::run(): MigrationReport`. Profiler hanya membaca; tidak menulis ke koneksi mana pun.
  - `legacy:profile {--report=}`: menulis laporan seperti `legacy:migrate` (`legacy-migration/profile-{Ymd-His}.md|json`), lalu mencetak jumlah temuan per kode.

Aturan tiap check:

| Check | Aturan | Kode |
| --- | --- | --- |
| `OrphanReferences` | Untuk setiap tabel bukan teknis dan setiap kolom `x_id` (kecuali `id`): tabel induk = `Str::plural(x)`, atau tabel itu sendiri untuk `parent_id`. Lewati kolom yang tabel induknya tidak ada di sumber (contoh: `user_activity_logs.user_id` → `users` ada; `submissions.submission_type_id` → `submission_types` ada). Nilai `null` bukan yatim. Satu `LEFT JOIN ... WHERE induk.id IS NULL` per pasangan. | `orphan_reference`, detail `"{kolom} → {induk}"` |
| `DuplicateEmails` | Kelompokkan `users.email` setelah `trim` + huruf kecil; kelompok > 1 → satu temuan per user. | `duplicate_email`, detail `"grup {n} akun"` |
| `InvalidEmails` | `filter_var(trim(email), FILTER_VALIDATE_EMAIL) === false`. | `invalid_email` |
| `UsersWithoutProfileOrRole` | `users` tanpa baris `user_profiles.user_id`; `users.role_id` null atau tidak ada di `roles`. | `user_without_profile`, `user_without_role` |
| `NidnQuality` | NIDN di-`trim`; `''`, `'-'`, dan string berisi hanya `0` dianggap kosong → `missing_nidn`. NIDN tidak kosong yang muncul di > 1 profil → `duplicate_nidn` per profil. | `missing_nidn`, `duplicate_nidn` |
| `ShiftedColumns` | Kolom identitas `user_profiles` (`sinta_id`, `scopus_id`, `google_scholar_id`, `kedaireka_id`, `niph`, `nip`, `nidn`, `pangkat`) yang cocok `/\.(png|jpe?g|gif|pdf|docx?|pptx?|xlsx?)$/i`. | `shifted_column`, detail `"{kolom} berisi nama file"` |
| `SubmissionStatuses` | `submission_status_id` di luar `1..5`, atau tidak ada di `submission_statuses`. | `unknown_status` |
| `ActiveSubmissionConflicts` | BR-SM-01: kelompok `(user_profile_id, submission_period_id, scheme_id)` dengan `is_submitted = 1` dan `submission_status_id <> 3` (Ditolak) berisi > 1 pengajuan → satu temuan per pengajuan. | `active_submission_conflict`, detail `"grup {n} pengajuan"` |

- [ ] **Step 1: Tulis test yang gagal**, satu berkas per check. Setiap test menyiapkan tabel dengan `legacyFixture(...)` + `legacyInsert(...)`, menjalankan satu check ke `MigrationReport` baru, lalu memeriksa `findingsOf(...)`. Assertion yang wajib ada:

```php
// DuplicateEmailsTest
it('matches emails across case and surrounding spaces', function () {
    legacyFixture('users');
    legacyInsert('users', [['id' => 1, 'email' => 'Dosen@itk.ac.id '], ['id' => 2, 'email' => 'dosen@itk.ac.id'], ['id' => 3, 'email' => 'lain@itk.ac.id']]);
    $report = new MigrationReport;
    (new DuplicateEmails)->run(app(LegacySource::class), $report);
    expect(array_map(fn ($f) => $f->sourceId, $report->findingsOf(FindingCode::DuplicateEmail)))->toBe([1, 2])
        ->and($report->toMarkdown())->not->toContain('dosen@itk.ac.id')->not->toContain('Dosen@itk.ac.id');
});
// NidnQualityTest
it('treats placeholder NIDNs as missing, not duplicated', function () {
    legacyFixture('user_profiles');
    legacyInsert('user_profiles', [['id' => 1, 'nidn' => '-'], ['id' => 2, 'nidn' => '-'], ['id' => 3, 'nidn' => ''], ['id' => 4, 'nidn' => '000'], ['id' => 5, 'nidn' => null], ['id' => 6, 'nidn' => '0010069201'], ['id' => 7, 'nidn' => ' 0010069201']]);
    // ... run NidnQuality
    expect(ids($report, FindingCode::MissingNidn))->toBe([1, 2, 3, 4, 5])
        ->and(ids($report, FindingCode::DuplicateNidn))->toBe([6, 7])
        ->and($report->toMarkdown())->not->toContain('0010069201');
});
// OrphanReferencesTest
it('flags a child whose parent row is gone and ignores nulls', function () {
    legacyFixture('submissions', 'user_profiles', 'submission_members');
    legacyInsert('user_profiles', [['id' => 1]]);
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 99]]);
    legacyInsert('submission_members', [['id' => 1, 'submission_id' => 10, 'user_profile_id' => null]]);
    // ... run OrphanReferences
    expect(array_map(fn ($f) => [$f->sourceTable, $f->sourceId, $f->detail], $report->findingsOf(FindingCode::OrphanReference)))
        ->toBe([['submissions', 11, 'user_profile_id → user_profiles']]);
});
it('skips columns whose parent table the source does not have', function () {
    legacyFixture('submissions');
    legacyInsert('submissions', [['id' => 1, 'scheme_id' => 5]]);
    // tidak ada tabel schemes → tidak ada temuan, tidak ada exception
});
// ShiftedColumnsTest: nama file .png di kedaireka_id → satu temuan dengan detail 'kedaireka_id berisi nama file';
//   google_scholar_id berisi nama orang → tidak ada temuan.
// ActiveSubmissionConflictsTest: dua pengajuan (profil 1, periode 7, skema 3) is_submitted=1 status 2 → dua temuan;
//   pasangan yang salah satunya Ditolak (status 3) atau is_submitted=0 → tidak ada temuan.
// UsersWithoutProfileOrRoleTest, InvalidEmailsTest, SubmissionStatusesTest: satu kasus positif dan satu negatif masing-masing.
```
`ids(MigrationReport $r, FindingCode $c): list<int>` ditaruh di `tests/Support/LegacyFixture.php`.

- [ ] **Step 2: Jalankan dan pastikan gagal**

Run: `$PEST tests/Feature/LegacyMigration/Profile`
Expected: FAIL, kelas check tidak ditemukan

- [ ] **Step 3: Implementasi kedelapan check, `DataProfiler`, dan `legacy:profile`**

Kueri ditulis lewat query builder yang jalan di MariaDB dan SQLite: kelompokkan di SQL, normalisasi email/NIDN di PHP. Ini aman karena tabel terbesar yang dikelompokkan (`users`, `user_profiles`, `submissions`) hanya ribuan baris.

- [ ] **Step 4: Jalankan dan pastikan lolos**

Run: `$PEST tests/Feature/LegacyMigration`
Expected: PASS

- [ ] **Step 5: Jalankan profiler ke dump asli** (container `legacy-db` dari Task 2 harus menyala)

Run: `docker compose -f docker/legacy-migration/compose.yml run --rm -e DB_HOST=127.0.0.1 -e DB_PORT=5433 -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" -e LEGACY_DB_PASSWORD=legacy -e APP_URL=http://localhost runner php artisan legacy:profile`
Expected: perintah selesai dengan kode 0 dan mencetak path laporan. Jumlah temuan konsisten dengan hitungan pemeriksaan builder di desain §3 dan §5:
- `user_without_profile` = 146
- `user_without_role` = 32
- `missing_nidn` ≈ 79
- `duplicate_nidn` mencakup 6 nilai
- `active_submission_conflict` mencakup 17 grup
- `shifted_column` ≥ 1, termasuk `user_profiles#2`

Selisih besar dari angka itu adalah bug di check, bukan di data: telusuri sebelum lanjut.

- [ ] **Step 6: Commit**

```bash
git add app/LegacyMigration app/Console/Commands/LegacyProfile.php tests/Feature/LegacyMigration tests/Support/LegacyFixture.php
git commit -m "feat(legacy): profil data v1"
```

---

### Task 7: Gate penuh dan serah terima

**Files:**
- Modify: `docs/plans/2026-11-11-fase-reuse-catatan-bug.md` (temuan yang belum diperbaiki, bila ada)

- [ ] **Step 1: Cek memori lalu jalankan gate PHP**

Run: `free -m` (≥ 3 GB available), lalu `docker run --rm --network host -v "$PWD":/app -w /app -u "$(id -u):$(id -g)" -e COMPOSER_PROCESS_TIMEOUT=0 -e DB_PORT=5433 -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" -e APP_URL=http://localhost simpas-ci:8.4 composer run quality`
Expected: pint bersih, phpstan dua tier 0 error, seluruh Pest PASS

- [ ] **Step 2: Jalankan gate frontend** (tidak ada perubahan FE, tapi AGENTS.md mewajibkan)

Run: `free -m`, lalu `npm run quality`
Expected: lolos

- [ ] **Step 3: Serahkan laporan profil ke pemilik.** Sampaikan jumlah temuan per kode, path laporan di `storage/app/private/legacy-migration/`, dan butir yang perlu diputuskan lewat `database/legacy/rules.php` (kolom bergeser, akun ganda). Jangan menyalin isi laporan yang memuat id ke chat publik. Temuan alat yang belum diperbaiki masuk catatan terpusat.

- [ ] **Step 4: Commit** (hanya bila Step 3 mengubah catatan terpusat)

```bash
git add docs/plans/2026-11-11-fase-reuse-catatan-bug.md
git commit -m "docs(legacy): catatan sisa MIG-1"
```
