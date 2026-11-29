#!/usr/bin/env bash
# Latihan migrasi data SIMPAS v1 ke v2 di staging, terukur per tahap (desain migrasi v1 §6.8).
# Jalankan dari akar checkout di VM sesudah deploy.sh:
#   scripts/staging/migrate-v1.sh <dump.sql> <storage-v1-dir>
# <storage-v1-dir> berisi `private/` dan `public/books/` hasil rsync dari server v1 (docker/legacy-migration/README.md,
# bagian File v1). Keduanya harus di luar checkout.
#
# Skrip ini SENGAJA tidak menyalakan situs (`artisan up`) maupun worker (`compose start queue scheduler`),
# juga saat gagal: situs baru dibuka oleh keputusan go (panduan docs/runbook/hari-pindah-migrasi-v1.md langkah C3).
set -euo pipefail

if [[ $# -ne 2 ]]; then
    echo "Pemakaian: scripts/staging/migrate-v1.sh <dump.sql> <storage-v1-dir>" >&2
    exit 2
fi

cd "$(dirname "$0")/../.."
# Jalur fisik, supaya checkout yang dibuka lewat symlink tetap dikenali pada pemeriksaan "di luar checkout".
root=$(pwd -P)
dump_arg=$1
storage_arg=$2

if [[ ! -f "$dump_arg" ]]; then
    echo "Dump tidak ditemukan: $dump_arg" >&2
    exit 1
fi
if [[ ! -d "$storage_arg/private" ]]; then
    echo "Folder storage v1 harus berisi private/: $storage_arg" >&2
    exit 1
fi
# B33: file buku v1 tersimpan di disk public v1.
if [[ ! -d "$storage_arg/public/books" ]]; then
    echo "Folder storage v1 harus berisi public/books/ (rsync storage/app/public/books dari v1): $storage_arg" >&2
    exit 1
fi

dump=$(realpath "$dump_arg")
storage=$(realpath "$storage_arg")

# Dump dan salinan storage berisi data pribadi: tidak boleh berada di dalam checkout (desain §6.9).
for path in "$dump" "$storage"; do
    if [[ "$path" == "$root" || "$path" == "$root"/* ]]; then
        echo "Dump dan storage v1 harus di luar checkout: $path" >&2
        exit 1
    fi
done

# `|| true`: tanpa baris SITE_HOST, grep keluar 1 dan pipefail menghentikan skrip sebelum pesan di bawah tampil.
site_host=$( (grep -E '^SITE_HOST=' .env || true) | tail -n 1 | cut -d= -f2- | sed -E "s/^(['\"])(.*)\1$/\2/")

if [[ -z "$site_host" ]]; then
    echo "SITE_HOST di .env kosong; isi dulu sebelum latihan." >&2
    exit 1
fi

# P7: APP_NAME menjadi nama pengirim email (MAIL_FROM_NAME) dan judul tab; bawaan Laravel tidak boleh sampai ke pengguna.
app_name=$( (grep -E '^APP_NAME=' .env || true) | tail -n 1 | cut -d= -f2- | sed -E "s/^(['\"])(.*)\1$/\2/")
if [[ -z "$app_name" || "$app_name" == "Laravel" ]]; then
    echo "APP_NAME di .env kosong atau masih 'Laravel'; isi APP_NAME=SIMPAS dulu (nama pengirim email)." >&2
    exit 1
fi

echo "Database dan berkas unggahan di $site_host akan dihapus lalu diisi ulang dari dump v1."
read -r -p "Ketik ulang nama host untuk melanjutkan: " answer

if [[ "$answer" != "$site_host" ]]; then
    echo "Nama host tidak cocok; dibatalkan, tidak ada yang diubah." >&2
    exit 1
fi

legacy_compose=docker/legacy-migration/compose.yml
legacy_restore=docker/legacy-migration/compose.restore.yml
legacy_db_container=simpas-legacy-migration-legacy-db-1
# Nama image runner ditetapkan `image:` di docker/legacy-migration/compose.yml, bukan dari penamaan bawaan Compose (B39).
runner_image=simpas-legacy-migration-runner

compose() {
    docker compose -f docker-compose.staging.yml "$@"
}

artisan() {
    compose exec -T app php artisan "$@"
}

legacy_compose() {
    docker compose -f "$legacy_compose" "$@"
}

# Container v1 selalu dibuang, juga saat gagal. Situs dan worker TIDAK dinyalakan di sini.
trap 'legacy_compose down -v || true' EXIT

if command -v openssl > /dev/null 2>&1; then
    secret=$(openssl rand -hex 16)
else
    secret=$(head -c16 /dev/urandom | od -An -tx1 | tr -d ' \n')
fi

stamp=$(date +%Y%m%d-%H%M%S)
report_dir=storage/app/private/legacy-migration
durations="$report_dir/durasi-$stamp.txt"
migrate_base="$report_dir/migrasi-$stamp"
verify_base="$report_dir/verifikasi-$stamp"

# Berkas durasi ditulis di host; folder laporan harus bisa ditulis runner (pengguna 33). Bit sticky: tiap
# pengguna hanya bisa menghapus atau mengganti nama berkasnya sendiri.
prepare_report_dir() {
    mkdir -p "$report_dir"
    chmod 1777 "$report_dir"
}

record() { # record <tahap> <detik> <hasil>
    printf '%s\t%ss\t%s\n' "$1" "$2" "$3" >> "$durations"
    echo "Tahap $1: $2 detik ($3)"
}

bypass_url() {
    echo "URL bypass situs (situs tetap dalam perawatan): https://$site_host/$secret"
}

print_summary() {
    echo "Durasi per tahap: $durations"
    echo "Laporan migrasi: $migrate_base.md"
    echo "Laporan pemeriksaan: $verify_base.md"
    bypass_url
}

# stage <nama> <perintah...>: ukur durasi; bila gagal, catat, cetak ringkasan (situs sudah dalam perawatan), berhenti.
stage() {
    local name=$1 start end status
    shift
    start=$(date +%s)
    # Subshell dengan set -e di luar konteks `if`, supaya perintah pertama yang gagal menghentikan tahapnya.
    set +e
    (
        set -e
        "$@"
    )
    status=$?
    set -e
    end=$(date +%s)
    if [[ $status -eq 0 ]]; then
        record "$name" $((end - start)) ok
        return 0
    fi
    record "$name" $((end - start)) gagal
    print_summary
    echo "Tahap gagal: $name. Berhenti; situs dan worker tetap mati." >&2
    exit 1
}

# Nama jaringan compose staging dicari lewat container postgres, bukan ditulis tetap.
staging_network() {
    local id
    id=$(compose ps -q postgres | head -n 1)
    if [[ -z "$id" ]]; then
        echo "Container postgres staging tidak berjalan." >&2
        return 1
    fi
    docker inspect -f '{{range $name, $net := .NetworkSettings.Networks}}{{$name}}{{"\n"}}{{end}}' "$id" | head -n 1
}

runner() {
    docker run --rm --network "$network" -u 33:33 -v "$root":/app -w /app \
        -v "$storage":/legacy-storage:ro -e LEGACY_STORAGE_PATH=/legacy-storage \
        -e LEGACY_DB_HOST="$legacy_db_container" -e LEGACY_DB_PORT=3306 \
        "$runner_image" "$@"
}

stage_maintenance() {
    artisan down --secret="$secret"
    compose stop queue scheduler
}

stage_clear_storage() {
    # `.gitignore` di tiap folder dipertahankan, juga folder laporan latihan (durasi dan laporan sebelumnya).
    compose exec -T app find storage/app/private storage/app/public -mindepth 1 ! -name .gitignore \
        ! -path "$report_dir" ! -path "$report_dir/*" -delete
}

stage_fresh_database() {
    artisan migrate:fresh --force
    artisan db:seed --class=ReferenceDataSeeder --force
}

stage_restore_dump() {
    legacy_compose down -v
    LEGACY_DUMP="$dump" docker compose -f "$legacy_compose" -f "$legacy_restore" up -d --wait legacy-db
    docker network connect "$network" "$legacy_db_container"
}

stage_build_runner() {
    legacy_compose build runner
}

stage_migrate() {
    runner php artisan legacy:migrate --report="/app/$migrate_base"
}

stage_verify() {
    runner php artisan legacy:verify --migrate-report="/app/$migrate_base.json" --report="/app/$verify_base"
}

network=$(staging_network)
prepare_report_dir

stage "perawatan" stage_maintenance
bypass_url
stage "kosongkan-storage" stage_clear_storage
stage "database-segar" stage_fresh_database
stage "pulihkan-dump" stage_restore_dump
stage "bangun-runner" stage_build_runner
stage "profil" runner php artisan legacy:profile
stage "migrate" stage_migrate

# legacy:verify keluar 1 bila menemukan masalah; laporannya tetap dibaca pemilik lewat URL bypass.
start=$(date +%s)
set +e
(
    set -e
    stage_verify
)
verify_status=$?
set -e
record "verify" $(($(date +%s) - start)) "kode $verify_status"

print_summary

if [[ $verify_status -eq 1 ]]; then
    echo "Latihan selesai, tetapi verifikasi menemukan masalah. Baca laporan pemeriksaan." >&2
    exit 1
fi
if [[ $verify_status -ne 0 ]]; then
    echo "Tahap gagal: verify (kode $verify_status). Berhenti; situs dan worker tetap mati." >&2
    exit 1
fi

echo "Latihan selesai. Situs masih dalam perawatan; worker mati."
