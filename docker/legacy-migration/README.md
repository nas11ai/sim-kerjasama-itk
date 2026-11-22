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

Pada nyala pertama, dump dipulihkan otomatis (beberapa menit). Selesai bila log memuat `ready for connections`
untuk kedua kalinya. Cek dengan:

```bash
docker compose -f docker/legacy-migration/compose.yml exec legacy-db \
  mariadb -uroot -plegacy simpas_v1 -N -e "select count(*) from users"
```

Container hanya terikat ke `127.0.0.1:33061`, tidak terbuka ke jaringan luar. Nilai ini sejalan dengan koneksi
`legacy` di aplikasi (`LEGACY_DB_HOST`, `LEGACY_DB_PORT=33061`, `LEGACY_DB_DATABASE=simpas_v1`,
`LEGACY_DB_USERNAME=root`, `LEGACY_DB_PASSWORD`).

## Menjalankan perintah lewat runner

Jalankan sebagai pengguna host supaya berkas yang ditulis ke repo tidak dimiliki root:

```bash
docker compose -f docker/legacy-migration/compose.yml run --rm \
  --user "$(id -u):$(id -g)" runner php artisan list
```

Runner memakai `network_mode: host` dan me-mount repo ke `/app`.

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
