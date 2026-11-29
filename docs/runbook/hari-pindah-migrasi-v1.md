# Panduan Migrasi Data SIMPAS v1 ke v2

Panduan ini untuk siapa pun yang ditugasi memindahkan data SIMPAS lama (v1) ke SIMPAS baru (v2), termasuk yang
belum pernah memegang proyek ini. Ikuti dari atas ke bawah. Setiap langkah memuat **perintah**, **hasil yang
benar**, dan **apa yang dilakukan kalau gagal**. Jangan melompati langkah.

Yang perlu Anda kuasai hanya dasar terminal Linux: masuk lewat SSH, menyalin perintah, dan membaca pesan.

## Gambaran singkat

```
 Server v1 (lama)                      VM v2 (staging / produksi)
 ┌──────────────────┐   1. dump DB     ┌────────────────────────────────────────┐
 │ MariaDB SIMPAS v1├─────────────────►│ /srv/migrasi-v1/simpas.sql             │
 │ storage v1       ├─────────────────►│ /srv/migrasi-v1/storage-v1/            │
 └──────────────────┘   2. salin file  │                                        │
                                       │ 3. scripts/staging/migrate-v1.sh       │
                                       │    (kosongkan v2, isi ulang dari v1,   │
                                       │     periksa hasilnya)                  │
                                       │ 4. baca laporan + uji manual           │
                                       │ 5. buka situs (hanya saat hari pindah) │
                                       └────────────────────────────────────────┘
```

Server v1 **hanya dibaca**, tidak pernah diubah, jadi kalau ada yang salah v1 tetap utuh. Ada dua kegiatan:

- **Latihan** (bagian B): dijalankan di staging, boleh diulang sesering perlu. Wajib bersih sebelum hari pindah.
- **Hari pindah** (bagian C): sekali, dengan data final.

> **Peringatan.** Skrip migrasi **menghapus seluruh database dan berkas unggahan v2** di mesin tempat ia dijalankan,
> lalu mengisinya ulang dari v1. Jangan pernah menjalankannya di server yang sudah dipakai pengguna sesudah go-live.

---

## A. Persiapan (sekali, sebelum latihan pertama)

### A1. Akses yang harus Anda punya

Minta semua akses ini **sebelum** mulai. Tanpa salah satunya, Anda akan berhenti di tengah jalan.

| Akses | Untuk apa | Cara mengecek |
| --- | --- | --- |
| SSH ke **server v1** | mengambil dump database dan file v1 | `ssh <user-v1>@<server-v1>` berhasil masuk |
| Nama database v1 dan akun MariaDB yang boleh membaca | `mysqldump` | di server v1: `mysql -u <user-db-v1> -p <db-v1> -e "select count(*) from users"` menampilkan angka |
| Path folder SIMPAS v1 di server v1 | lokasi berkas unggahan v1 | di server v1: `ls <path-simpas-v1>/storage/app` menampilkan `private` dan `public` |
| SSH ke **VM v2** dengan kunci yang juga bisa masuk ke server v1 | menjalankan migrasi dan menarik data | `ssh ubuntu@<ip-vm>`, lalu dari dalam VM `ssh <user-v1>@<server-v1> true` tanpa galat |
| VM v2 sudah terpasang SIMPAS v2 | tempat migrasi | di VM: `ls ~/simpas/scripts/staging/migrate-v1.sh` ada (pemasangan: [`docs/qa/staging.md`](../qa/staging.md)) |
| Kata sandi Basic Auth staging | membuka situs untuk uji | dari pemilik atau yang memasang staging |
| **Satu akun admin v1 nyata** beserta kata sandinya | uji login sesudah migrasi | dari pemilik |
| Persetujuan pemilik menaruh data asli di staging | aturan data pribadi | tertulis di [`docs/plans/keputusan-pemilik.md`](../plans/keputusan-pemilik.md) butir P13 |

### A2. Isian placeholder

Di panduan ini, tulisan berkurung sudut `<...>` harus Anda ganti dengan nilai sebenarnya. Catat di catatan pribadi,
**jangan** di repo (nilainya rahasia).

| Placeholder | Contoh bentuk | Arti |
| --- | --- | --- |
| `<server-v1>` | `simpas.itk.ac.id` | alamat server v1 |
| `<user-v1>` | `admin` | akun SSH di server v1 |
| `<db-v1>` | `simpas` | nama database MariaDB v1 |
| `<user-db-v1>` | `simpas` | akun MariaDB v1 |
| `<path-simpas-v1>` | `/var/www/simpas` | folder aplikasi v1 di server v1 |
| `<ip-vm>` | `152.67.10.20` | alamat VM v2 |
| `<SITE_HOST>` | `152.67.10.20.sslip.io` | alamat situs v2, ada di `.env` VM |

### A3. Yang tidak perlu Anda isi

Batas skema, tanggal periode, NIDN ganda, dan komponen RAB **sudah diputuskan** dan dihitung otomatis dari data v1
saat migrasi. Jangan menyunting `database/legacy/*.php` kecuali diminta developer.

---

## B. Latihan di staging

Perkiraan waktu: 30 sampai 60 menit untuk latihan pertama, kebanyakan menunggu salinan file. Tanpa file, migrasi
sendiri sekitar 1 menit dan pemeriksaan sekitar 20 detik. Lama salin file asli belum pernah diukur: catat di B9.

### B1. Masuk ke VM dan perbarui kode

```bash
ssh ubuntu@<ip-vm>
cd ~/simpas
scripts/staging/deploy.sh
```

**Benar bila** baris terakhir `Selesai. Buka https://<SITE_HOST>`.
**Kalau gagal:** baca bagian "Masalah umum" di [`docs/qa/staging.md`](../qa/staging.md); jangan lanjut sebelum deploy berhasil.

### B2. Cek tiga pengaturan wajib

```bash
grep -E '^(APP_NAME|MAIL_MAILER|SITE_HOST)=' .env
```

**Benar bila** hasilnya seperti ini (`SITE_HOST` sesuai VM Anda):

```
SITE_HOST=152.67.10.20.sslip.io
APP_NAME=SIMPAS
MAIL_MAILER=log
```

**Kalau berbeda:** buka `.env` (`nano .env`) dan perbaiki. `MAIL_MAILER=log` penting: tidak ada email terkirim ke
pengguna asli selama latihan. `APP_NAME` yang kosong atau masih `Laravel` membuat skrip menolak jalan.

### B3. Siapkan folder data (sekali saja)

```bash
sudo mkdir -p /srv/migrasi-v1/storage-v1/private /srv/migrasi-v1/storage-v1/public/books
sudo chown -R "$USER" /srv/migrasi-v1
df -h /srv
```

**Benar bila** `df` menunjukkan sisa ruang paling sedikit tiga kali ukuran storage v1 ditambah dump. Ukuran storage
v1 terlihat di server v1 dengan `du -sh <path-simpas-v1>/storage/app`.

Folder ini sengaja **di luar** `~/simpas`: dump dan file berisi data pribadi dan tidak boleh masuk repo. Skrip
menolak jalan bila data ada di dalam checkout.

### B4. Ambil dump database v1

Di **server v1**:

```bash
ssh <user-v1>@<server-v1>
mysqldump --single-transaction --routines -u <user-db-v1> -p <db-v1> > simpas.sql
ls -lh simpas.sql
head -c 200 simpas.sql
exit
```

**Benar bila** ukuran berkas bukan 0, dan `head` diawali komentar `-- MariaDB dump` atau `-- MySQL dump`.
`--single-transaction` membuat salinan konsisten tanpa mengunci v1, jadi aman dijalankan saat v1 masih dipakai.

Lalu di **VM**, tarik berkasnya dan hapus salinan di server v1 supaya tidak tertinggal:

```bash
scp <user-v1>@<server-v1>:simpas.sql /srv/migrasi-v1/simpas.sql
ssh <user-v1>@<server-v1> rm simpas.sql
```

### B5. Salin file v1

Di **VM**, dua perintah ini. Keduanya hanya membaca server v1 dan boleh diulang (berkas yang sudah sama dilewati):

```bash
rsync -a --delete --info=progress2 <user-v1>@<server-v1>:<path-simpas-v1>/storage/app/private/ /srv/migrasi-v1/storage-v1/private/
rsync -a --delete --info=progress2 <user-v1>@<server-v1>:<path-simpas-v1>/storage/app/public/books/ /srv/migrasi-v1/storage-v1/public/books/
```

Perhatikan **garis miring di akhir** setiap path: tanpa itu rsync membuat folder bertingkat yang salah. Baris kedua
untuk file buku v1, yang tersimpan di tempat berbeda dari file lain.

**Benar bila** keduanya selesai tanpa `error`, dan `ls /srv/migrasi-v1/storage-v1/private` menampilkan folder
seperti `avatar`.
**Kalau `Permission denied`:** akun `<user-v1>` tidak boleh membaca storage v1; minta akses baca ke pengelola server.

### B6. Jalankan migrasi

Di **VM**:

```bash
cd ~/simpas
scripts/staging/migrate-v1.sh /srv/migrasi-v1/simpas.sql /srv/migrasi-v1/storage-v1
```

Skrip meminta Anda **mengetik ulang nama host** (`SITE_HOST`) sebagai pengaman. Ketik persis, lalu Enter. Sesudah itu
skrip berjalan sendiri dan mencetak tiap tahap, kurang lebih seperti ini (angka detik akan berbeda):

```
Tahap perawatan: 2 detik (ok)
URL bypass situs (situs tetap dalam perawatan): https://<SITE_HOST>/<kode-acak>
Tahap kosongkan-storage: 1 detik (ok)
Tahap database-segar: 40 detik (ok)
Tahap pulihkan-dump: 300 detik (ok)
Tahap bangun-runner: 20 detik (ok)
Tahap profil: 15 detik (ok)
Tahap migrate: 70 detik (ok)
Tahap verify: 20 detik (kode 0)
Durasi per tahap: storage/app/private/legacy-migration/durasi-<waktu>.txt
Laporan migrasi: storage/app/private/legacy-migration/migrasi-<waktu>.md
Laporan pemeriksaan: storage/app/private/legacy-migration/verifikasi-<waktu>.md
URL bypass situs (situs tetap dalam perawatan): https://<SITE_HOST>/<kode-acak>
Latihan selesai. Situs masih dalam perawatan; worker mati.
```

**Simpan URL bypass** yang dicetak: selama perawatan, situs hanya bisa dibuka lewat alamat itu.

Tahap `pulihkan-dump` paling lama dan tampak diam. Itu normal; tunggu, batasnya 15 menit.

**Benar bila** baris terakhir `Latihan selesai. Situs masih dalam perawatan; worker mati.`
**Kalau muncul `Tahap gagal: <nama tahap>`:** lihat bagian D. Situs tetap dalam perawatan, jadi tidak ada yang rusak
di mata pengguna. Perbaiki penyebabnya, lalu jalankan B6 lagi dari awal.

### B7. Baca hasil

Semua hasil ada di VM, folder `~/simpas/storage/app/private/legacy-migration/`:

| Berkas | Isinya |
| --- | --- |
| `durasi-<waktu>.txt` | lama tiap tahap; **catat totalnya**, dipakai untuk mengumumkan lama penutupan v1 |
| `verifikasi-<waktu>.md` | laporan pemeriksaan, **yang terpenting** |
| `migrasi-<waktu>.md` | laporan rinci migrasi, untuk developer bila ada masalah |

Buka laporan pemeriksaan:

```bash
less ~/simpas/storage/app/private/legacy-migration/verifikasi-*.md
```

Laporan hanya memuat nomor id dan nama tabel, tanpa data pribadi. Boleh disalin ke laptop lalu dikirim ke developer:
`scp ubuntu@<ip-vm>:~/simpas/storage/app/private/legacy-migration/verifikasi-*.md .`

Lihat tabel **Ringkasan temuan** di bagian atas:

| Kode di ringkasan | Arti | Tindakan |
| --- | --- | --- |
| `accepted_exception` | data v1 yang memang tidak sempurna, tetapi sudah diputuskan boleh (sekitar 1.000 baris) | tidak ada |
| `owner_sample` | daftar pengajuan contoh untuk diuji manual (sekitar 25) | lakukan B8 |
| `invariant_violation` | data hasil migrasi melanggar aturan v2 | **berhenti**, kirim laporan ke developer |
| `unexplained_difference` | ada baris v1 yang hilang tanpa alasan | **berhenti**, kirim laporan ke developer |

Bila ada bagian **Kegagalan** (salah satu pemeriksaan gagal jalan), perlakukan seperti `invariant_violation`.

Latihan **bersih** bila ringkasan hanya berisi `accepted_exception` dan `owner_sample`, tanpa bagian Kegagalan.

### B8. Uji manual lewat browser

1. Buka URL bypass dari B6 di browser. Isi kata sandi Basic Auth bila diminta. Browser lalu masuk ke situs v2.
2. **Login** dengan akun admin v1 nyata dan **kata sandi lamanya**: kata sandi lama tetap berlaku di v2.
3. Dari bagian **Contoh uji pemilik** di laporan, ambil 5 baris yang jenis dan statusnya berbeda. Setiap baris
   berbentuk `form_submissions#123: jenis Penelitian, approved, v1 #456`. Buka
   `https://<SITE_HOST>/admin/submissions/123` (angka sesudah `#` pertama), lalu cocokkan judul, status, dan anggotanya
   dengan pengajuan #456 di v1.
4. Buka juga daftar luaran salah satu pengajuan yang disetujui, serta halaman pengumuman.
5. Isi tabel ini:

| Yang dicek | Hasil (cocok / tidak, catatan) |
| --- | --- |
| Login akun admin v1 dengan kata sandi lama | |
| Contoh 1 sampai 5 cocok dengan v1 | |
| Foto profil dan berkas proposal bisa dibuka | |
| Luaran dan pengumuman tampil | |

Kalau ada yang **tidak cocok**, catat nomor id-nya dan kirim ke developer bersama laporan.

### B9. Catat dan kirim hasil latihan

Kirim ke pemilik, atau tulis di [`docs/plans/keputusan-pemilik.md`](../plans/keputusan-pemilik.md) butir P5 dan P13:
mesin yang dipakai, total durasi dari `durasi-*.txt`, kode `verify` (baris `Tahap verify`), tabel B8, dan apakah
latihan bersih.

Ulangi B4 sampai B9 sampai latihan bersih. Setidaknya **satu latihan terakhir** memakai dump dan salinan file yang
diambil dengan cara yang persis sama dengan hari pindah.

### B10. Sesudah latihan

Situs staging dibiarkan dalam perawatan sesudah latihan. Bila staging perlu dipakai lagi oleh penguji QA, isi ulang
data ujinya. Perintah ini sekaligus menghapus data v1 dari staging dan menyalakan kembali situs serta worker:

```bash
cd ~/simpas
scripts/staging/reset-data.sh
```

Lalu lakukan pembersihan di bagian E.

---

## C. Hari pindah

Jalankan hanya sesudah latihan terakhir bersih dan pemilik menetapkan tanggal (butir P14). Hari pindah dijalankan di
mesin yang memakai tata letak staging (`docker-compose.staging.yml`, folder `~/simpas`). **Kalau server produksi
memakai tata letak lain, berhenti dan tanyakan developer**: skrip ini belum diuji di sana.

### C1. Seminggu sebelumnya

- [ ] Umumkan ke pengguna: tanggal, jam mulai, perkiraan lama v1 tidak bisa dipakai (durasi latihan ditambah cadangan
      satu jam), dan bahwa kata sandi lama tetap berlaku.
- [ ] Pastikan semua akses di A1 masih berlaku.

### C2. Urutan pada hari itu

| # | Langkah | Di mana | Perintah atau rujukan |
| --- | --- | --- | --- |
| 1 | Matikan v1 (mode perawatan). Sesudah ini tidak boleh ada data baru di v1. | server v1 | `cd <path-simpas-v1> && php artisan down` |
| 2 | Ambil dump final | server v1, lalu VM | B4 |
| 3 | Salin file final | VM | B5 |
| 4 | Jalankan migrasi | VM | B6 |
| 5 | Baca laporan | VM | B7, harus **bersih** |
| 6 | Uji manual | browser | B8 |
| 7 | Putuskan **go / no-go** bersama pemilik | | go hanya bila langkah 5 dan 6 bersih |
| 8a | **Go:** buka v2 | VM | C3 |
| 8b | **No-go:** kembalikan v1 | server v1 | C4 |

### C3. Go: membuka v2

```bash
cd ~/simpas
docker compose exec -T app php artisan up
docker compose start queue scheduler
```

Lalu:

- arahkan pengguna ke alamat v2;
- pindahkan v1 ke alamat terpisah dan biarkan **hanya bisa dibaca** sebagai rujukan selama masa transisi;
- serahkan ke operator LPPM daftar tindak lanjut: bagian **Tindak lanjut operator** (`operator_follow_up`) di
  `migrasi-<waktu>.md`, berisi pengajuan yang statusnya menggantung dan review yang perlu dibuka ulang;
- minta admin memeriksa batas skema (Konfigurasi Skema) dan tenggat periode yang masih berjalan (Perpanjang Periode).
  Keduanya dihitung otomatis dari v1 dan bisa diubah kapan saja tanpa migrasi ulang;
- catat waktu go di [`docs/plans/keputusan-pemilik.md`](../plans/keputusan-pemilik.md).

Mulai saat ini **jangan pernah menjalankan `migrate-v1.sh` lagi** di mesin ini: skrip akan menghapus data baru pengguna.

### C4. No-go: membatalkan

```bash
cd <path-simpas-v1> && php artisan up      # di server v1
```

v1 kembali seperti semula; tidak ada yang hilang karena v1 tidak pernah diubah. v2 dibiarkan dalam perawatan
(**jangan** `artisan up`) dengan worker tetap mati. Catat penyebabnya, kirim ke developer, lalu jadwalkan latihan
ulang (bagian B).

---

## D. Masalah umum

| Pesan atau gejala | Penyebab | Yang dilakukan |
| --- | --- | --- |
| `Pemakaian: scripts/staging/migrate-v1.sh <dump.sql> <storage-v1-dir>` | argumen kurang | jalankan dengan dua path seperti di B6 |
| `Dump tidak ditemukan` | path dump salah | `ls -lh /srv/migrasi-v1/simpas.sql`, ulangi B4 |
| `Folder storage v1 harus berisi private/` atau `... public/books/` | B3 atau B5 belum dijalankan | ulangi B3 dan B5 |
| `Dump dan storage v1 harus di luar checkout` | data disimpan di dalam `~/simpas` | pindahkan ke `/srv/migrasi-v1/` |
| `SITE_HOST di .env kosong` atau `APP_NAME di .env kosong atau masih 'Laravel'` | `.env` belum lengkap | B2 |
| `Nama host tidak cocok; dibatalkan` | salah ketik saat konfirmasi | jalankan B6 lagi; belum ada yang diubah |
| `Container postgres staging tidak berjalan` | staging mati | B1, lalu B6 |
| `Tahap gagal: perawatan` | situs tidak bisa masuk perawatan | B1, lalu B6 |
| `Tahap gagal: pulihkan-dump` | dump rusak atau terpotong, atau memori VM habis | cek B4 (`head`, ukuran), ambil dump ulang; cek memori dengan `free -h` |
| `Tahap gagal: profil` atau `migrate` | data v1 dalam bentuk yang belum dikenal | kirim `migrasi-<waktu>.md` ke developer; jangan mengakali data |
| `Latihan selesai, tetapi verifikasi menemukan masalah` | pemeriksaan menemukan pelanggaran | B7; kirim laporan ke developer |
| URL bypass tidak bisa dibuka | rahasianya berganti, atau tahap perawatan sendiri gagal | pasang rahasia baru: `docker compose exec -T app php artisan down --secret=<kode-baru>`, lalu buka `https://<SITE_HOST>/<kode-baru>` |
| Login akun v1 gagal | akun itu diblokir di v1, atau email salah ketik | coba akun admin lain; catat untuk developer |
| Hampir semua file tercatat `missing_file` di laporan migrasi | B5 belum jalan atau path-nya salah | `ls /srv/migrasi-v1/storage-v1/private`, ulangi B5 lalu B6 |

Pada hari pindah, **jangan** menjalankan `artisan up` sesudah tahap gagal: v2 hanya dibuka pada keputusan go (C3).

---

## E. Pembersihan data asli

Sesudah go, atau sesudah latihan yang tidak akan diulang dalam waktu dekat. Di **VM**:

```bash
rm -f /srv/migrasi-v1/simpas.sql
rm -rf /srv/migrasi-v1/storage-v1
cd ~/simpas && docker compose -f docker/legacy-migration/compose.yml down -v
```

Pastikan tidak ada dump atau salinan storage v1 tertinggal di tempat lain: server v1 (berkas `simpas.sql` dari B4),
laptop, folder unduhan, cadangan, atau repo. Laporan di `storage/app/private/legacy-migration/` hanya berisi id dan
boleh disimpan untuk penelusuran.

---

## Untuk developer

- Rincian teknis (menyalakan database v1 lokal, urutan langkah, isi laporan, keputusan builder):
  [`docker/legacy-migration/README.md`](../../docker/legacy-migration/README.md).
- Desain: [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) (§6.8, §6.9).
- Keputusan dan pekerjaan pemilik: [`docs/plans/keputusan-pemilik.md`](../plans/keputusan-pemilik.md).
- Skrip latihan diuji dengan `docker` palsu (`bash tests/scripts/migrate-v1-test.sh`); job CI `scripts` menjalankannya
  bersama `shellcheck -x scripts/staging/*.sh tests/scripts/*.sh` di setiap PR.
- Perintah pengambilan data v1 (B4, B5) hanya ditulis di panduan ini; README menunjuk ke sini (B39).
