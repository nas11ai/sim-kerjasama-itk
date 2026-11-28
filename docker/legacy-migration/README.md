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
`legacy:migrate` menolak jalan bila `legacy_id_maps` atau `form_submissions` berisi baris. Contoh dengan port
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

## File v1

Unggahan v1 (mis. foto profil) hidup di storage v1, bukan di database. Migrasi menyalinnya dari salinan
hanya-baca, jadi runner tidak pernah menyentuh storage v1 yang asli.

1. Di server v1 salin storage ke mesin lokal. Perintah ini bisa diulang; pada hari pindah cukup jalankan lagi:

   ```bash
   rsync -a --delete <user>@<server-v1>:/path/simpas/storage/app/private/ /path/lokal/storage-v1/private/
   ```

2. Pasang salinan itu ke runner hanya-baca dan tunjuk lewat env (mount `:ro` membuat sumber file tidak bisa ditulis):

   ```bash
   -v /path/lokal/storage-v1:/legacy-storage:ro -e LEGACY_STORAGE_PATH=/legacy-storage
   ```

3. File yang dirujuk masuk ke `storage/app/private/legacy/`; manifestnya (jalur sumber dan target, ukuran, SHA-256,
   status `copied`/`missing`/`rejected`) ada di tabel `legacy_files`. Jalur dan isi file tidak pernah masuk laporan,
   hanya temuan `missing_file` dan `rejected_file` per baris dan kolom. `LEGACY_STORAGE_PATH` yang kosong atau
   bukan direktori membuat jalan gagal di `persiapan`.
4. Salinan storage berisi data pribadi: jangan simpan di dalam repo.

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
