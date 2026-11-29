#!/usr/bin/env bash
# Uji scripts/staging/migrate-v1.sh dengan `docker` palsu. Tidak menyentuh Docker sungguhan.
# Jalankan manual dari akar repo: bash tests/scripts/migrate-v1-test.sh
set -euo pipefail

repo=$(cd "$(dirname "$0")/../.." && pwd)
script_src="$repo/scripts/staging/migrate-v1.sh"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

failures=0
fail() {
    echo "GAGAL: $*" >&2
    failures=$((failures + 1))
}

# docker palsu: mencatat argumen, sukses, kecuali argumen memuat $FAKE_DOCKER_FAIL.
mkdir -p "$work/bin"
cat > "$work/bin/docker" <<'FAKE'
#!/usr/bin/env bash
echo "$*" >> "$FAKE_LOG"
if [[ -n "${FAKE_DOCKER_FAIL:-}" && "$*" == *"$FAKE_DOCKER_FAIL"* ]]; then
    exit "${FAKE_DOCKER_FAIL_CODE:-1}"
fi
case "$1" in
    inspect) echo "simpas_staging_default" ;;
    compose) if [[ "$*" == *" ps -q "* ]]; then echo "fakecontainerid"; fi ;;
esac
exit 0
FAKE
chmod +x "$work/bin/docker"

# Kerangka checkout dan data di luarnya, dibuat ulang untuk tiap kasus.
setup() {
    rm -rf "$work/checkout" "$work/data"
    mkdir -p "$work/checkout/scripts/staging" "$work/checkout/storage/app/private" "$work/checkout/storage/app/public" \
        "$work/data/storage/private" "$work/data/storage/public/books"
    cp "$script_src" "$work/checkout/scripts/staging/migrate-v1.sh" 2> /dev/null || true
    touch "$work/checkout/storage/app/private/.gitignore" "$work/checkout/storage/app/public/.gitignore"
    printf 'APP_NAME=SIMPAS\nSITE_HOST=staging.example.test\n' > "$work/checkout/.env"
    echo "-- dump" > "$work/data/dump.sql"
    : > "$work/log"
}

# run <stdin> <args...>: keluaran di $work/out, kode keluar di $work/code.
run() {
    local input=$1
    shift
    set +e
    (
        cd "$work/checkout"
        PATH="$work/bin:$PATH" FAKE_LOG="$work/log" bash scripts/staging/migrate-v1.sh "$@" <<< "$input"
    ) > "$work/out" 2>&1
    echo $? > "$work/code"
    set -e
}

line_of() { grep -n -m1 -F -- "$1" "$work/log" | cut -d: -f1; }
durations() { find "$work/checkout/storage/app/private/legacy-migration" -maxdepth 1 -name 'durasi-*.txt' 2> /dev/null | head -n 1; }

dump="$work/data/dump.sql"
store="$work/data/storage"

# Kasus 1: urutan perintah pada jalan sukses.
setup
run "staging.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" == 0 ]] || fail "kasus 1: kode keluar bukan 0: $(cat "$work/out")"
prev=0
for pattern in \
    "exec -T app php artisan down --secret=" \
    "stop queue scheduler" \
    "find storage/app/private storage/app/public" \
    "artisan migrate:fresh --force" \
    "artisan db:seed --class=ReferenceDataSeeder --force" \
    "legacy-migration/compose.yml down -v" \
    "compose.restore.yml up -d --wait legacy-db" \
    "network connect simpas_staging_default simpas-legacy-migration-legacy-db-1" \
    "legacy-migration/compose.yml build runner" \
    "php artisan legacy:profile" \
    "php artisan legacy:migrate --report=" \
    "php artisan legacy:verify --migrate-report="; do
    n=$(line_of "$pattern" || true)
    if [[ -z "$n" ]]; then
        fail "kasus 1: perintah tidak ada: $pattern"
        continue
    fi
    ((n > prev)) || fail "kasus 1: urutan salah di: $pattern"
    prev=$n
done
last=$(tail -n 1 "$work/log")
[[ "$last" == *"legacy-migration/compose.yml down -v" ]] || fail "kasus 1: perintah terakhir bukan down -v: $last"
grep -q -- "-u 33:33" "$work/log" || fail "kasus 1: runner tidak memakai -u 33:33"
grep -q -- "-e LEGACY_DB_HOST=simpas-legacy-migration-legacy-db-1" "$work/log" || fail "kasus 1: LEGACY_DB_HOST tidak diteruskan"
grep -q -F -- "$store:/legacy-storage:ro" "$work/log" || fail "kasus 1: storage v1 tidak dipasang hanya-baca"
grep -Eq "https://staging.example.test/[0-9a-f]{32}" "$work/out" || fail "kasus 1: URL bypass tidak dicetak"
url_at=$(grep -n -m1 -E "https://staging.example.test/[0-9a-f]{32}" "$work/out" | cut -d: -f1 || true)
clear_at=$(grep -n -m1 -F "Tahap kosongkan-storage" "$work/out" | cut -d: -f1 || true)
if [[ -z "$url_at" || -z "$clear_at" ]] || ((url_at >= clear_at)); then
    fail "kasus 1: URL bypass tidak dicetak sesudah tahap perawatan"
fi
[[ "$(stat -c %a "$work/checkout/storage/app/private/legacy-migration")" == 1777 ]] || fail "kasus 1: folder laporan bukan 1777 (sticky)"
[[ -n "$(durations)" ]] || fail "kasus 1: berkas durasi tidak ada"
grep -q "verify" "$work"/checkout/storage/app/private/legacy-migration/durasi-*.txt || fail "kasus 1: durasi tahap verify tidak tercatat"
if grep -q "—" "$work/out"; then fail "kasus 1: keluaran memuat em dash"; fi

# Kasus 2: tidak pernah menyalakan situs atau worker, juga saat gagal.
for failing in "" "legacy:migrate" "legacy:verify"; do
    setup
    FAKE_DOCKER_FAIL="$failing" run "staging.example.test" "$dump" "$store"
    if grep -Eq "artisan up|start queue|start scheduler" "$work/log"; then
        fail "kasus 2 ($failing): menyalakan situs atau worker"
    fi
done

# Kasus 3: tahap gagal menghentikan jalan, dilaporkan, dan container v1 tetap dibuang.
setup
FAKE_DOCKER_FAIL="legacy:migrate" run "staging.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 3: kode keluar 0 padahal tahap gagal"
if grep -q "legacy:verify" "$work/log"; then fail "kasus 3: verify tetap jalan setelah migrate gagal"; fi
grep -qF "Tahap gagal: migrate." "$work/out" || fail "kasus 3: tahap yang gagal tidak disebut"
grep -Eq "https://staging.example.test/[0-9a-f]{32}" "$work/out" || fail "kasus 3: URL bypass tidak dicetak saat gagal"
grep -qF "Laporan migrasi: storage/app/private/legacy-migration/migrasi-" "$work/out" || fail "kasus 3: ringkasan tidak dicetak saat gagal"
[[ "$(tail -n 1 "$work/log")" == *"compose.yml down -v" ]] || fail "kasus 3: container v1 tidak dibuang"
[[ -n "$(durations)" ]] || fail "kasus 3: berkas durasi tidak ditulis"

# Kasus 4: verify keluar 1 dilaporkan sebagai masalah, tetapi URL bypass tetap dicetak.
setup
FAKE_DOCKER_FAIL="legacy:verify" run "staging.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 4: kode keluar 0 padahal verifikasi bermasalah"
grep -q "verifikasi menemukan masalah" "$work/out" || fail "kasus 4: pesan verifikasi tidak ada"
grep -Eq "https://staging.example.test/[0-9a-f]{32}" "$work/out" || fail "kasus 4: URL bypass tidak dicetak"

# Kasus 5: argumen salah ditolak tanpa menyentuh docker.
setup
run "staging.example.test"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 5: tanpa argumen diterima"
[[ ! -s "$work/log" ]] || fail "kasus 5: docker dipanggil tanpa argumen"

setup
run "staging.example.test" "$work/data/tidak-ada.sql" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 5: dump tidak ada diterima"
[[ ! -s "$work/log" ]] || fail "kasus 5: docker dipanggil untuk dump tidak ada"

setup
rm -rf "$work/data/storage/private"
run "staging.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 5: storage tanpa private diterima"
[[ ! -s "$work/log" ]] || fail "kasus 5: docker dipanggil untuk storage tanpa private"

# B33: file buku v1 ada di disk public v1, jadi salinan storage wajib memuat public/books.
setup
rm -rf "$work/data/storage/public"
run "staging.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 5: storage tanpa public/books diterima"
grep -qF "public/books" "$work/out" || fail "kasus 5: pesan public/books tidak tampil"
[[ ! -s "$work/log" ]] || fail "kasus 5: docker dipanggil untuk storage tanpa public/books"

setup
mkdir -p "$work/checkout/salinan/storage/private" "$work/checkout/salinan/storage/public/books"
cp "$dump" "$work/checkout/salinan/dump.sql"
run "staging.example.test" "$work/checkout/salinan/dump.sql" "$work/checkout/salinan/storage"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 5: data di dalam checkout diterima"
[[ ! -s "$work/log" ]] || fail "kasus 5: docker dipanggil untuk data di dalam checkout"

# Kasus 6: host salah ketik membatalkan tanpa menyentuh docker.
setup
run "host-lain.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 6: host salah diterima"
[[ ! -s "$work/log" ]] || fail "kasus 6: docker dipanggil padahal dibatalkan"

# Kasus 7: tahap awal gagal sesudah situs dimatikan: URL bypass dan ringkasan tetap dicetak, seed tidak jalan.
setup
FAKE_DOCKER_FAIL="migrate:fresh" run "staging.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 7: kode keluar 0 padahal tahap gagal"
grep -qF "Tahap gagal: database-segar." "$work/out" || fail "kasus 7: tahap yang gagal tidak disebut"
grep -Eq "https://staging.example.test/[0-9a-f]{32}" "$work/out" || fail "kasus 7: URL bypass tidak dicetak"
grep -qF "Durasi per tahap: storage/app/private/legacy-migration/durasi-" "$work/out" || fail "kasus 7: ringkasan tidak dicetak"
if grep -q "db:seed" "$work/log"; then fail "kasus 7: seed tetap jalan setelah migrate:fresh gagal"; fi
if grep -q "legacy:" "$work/log"; then fail "kasus 7: perintah legacy tetap jalan"; fi
[[ "$(tail -n 1 "$work/log")" == *"compose.yml down -v" ]] || fail "kasus 7: container v1 tidak dibuang"

# Kasus 8: .env tanpa SITE_HOST menampilkan pesan, bukan keluar diam-diam karena pipefail.
setup
printf 'APP_NAME=SIMPAS\nAPP_ENV=staging\n' > "$work/checkout/.env"
run "staging.example.test" "$dump" "$store"
[[ "$(cat "$work/code")" != 0 ]] || fail "kasus 8: tanpa SITE_HOST diterima"
grep -qF "SITE_HOST di .env kosong" "$work/out" || fail "kasus 8: pesan SITE_HOST tidak tampil: $(cat "$work/out")"
[[ ! -s "$work/log" ]] || fail "kasus 8: docker dipanggil tanpa SITE_HOST"

# Kasus 8b (P7): APP_NAME bawaan Laravel atau kosong ditolak sebelum docker, karena nama itu menjadi pengirim email.
for app_name in "APP_NAME=Laravel" "APP_NAME=" ""; do
    setup
    printf '%s\nSITE_HOST=staging.example.test\n' "$app_name" > "$work/checkout/.env"
    run "staging.example.test" "$dump" "$store"
    [[ "$(cat "$work/code")" != 0 ]] || fail "kasus 8b: '$app_name' diterima"
    grep -qF "APP_NAME" "$work/out" || fail "kasus 8b: pesan APP_NAME tidak tampil untuk '$app_name'"
    [[ ! -s "$work/log" ]] || fail "kasus 8b: docker dipanggil untuk '$app_name'"
done

# Kasus 9: checkout yang dibuka lewat symlink tetap menolak data di dalamnya.
setup
ln -s "$work/checkout" "$work/tautan"
mkdir -p "$work/checkout/salinan/storage/private" "$work/checkout/salinan/storage/public/books"
cp "$dump" "$work/checkout/salinan/dump.sql"
set +e
(
    cd "$work/tautan"
    PATH="$work/bin:$PATH" FAKE_LOG="$work/log" bash scripts/staging/migrate-v1.sh "$work/checkout/salinan/dump.sql" \
        "$work/checkout/salinan/storage" <<< "staging.example.test"
) > "$work/out" 2>&1
code=$?
set -e
rm -f "$work/tautan"
[[ "$code" != 0 ]] || fail "kasus 9: data di dalam checkout lewat symlink diterima"
[[ ! -s "$work/log" ]] || fail "kasus 9: docker dipanggil untuk data di dalam checkout lewat symlink"

if ((failures > 0)); then
    echo "$failures pemeriksaan gagal." >&2
    exit 1
fi
echo "Semua kasus lolos."
