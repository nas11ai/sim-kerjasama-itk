# Runbook: latihan dan hari pindah migrasi SIMPAS v1 ke v2

Mengikuti desain migrasi `docs/design/2026-11-22-migrasi-data-v1-design.md` §6.8 dan §6.9. Perintah panjang (rsync, runner)
ada di `docker/legacy-migration/README.md`; runbook ini hanya menunjuknya. `<server-v1>`, `<user>`, dan path adalah
placeholder: isi dengan nilai sebenarnya, jangan menuliskannya ke repo.

Dump dan salinan storage berisi data pribadi. Simpan **di luar checkout**, tidak pernah di git atau lingkungan publik.

## A. Persiapan (sebelum latihan resmi)

Jawaban pemilik ada di `docs/plans/keputusan-pemilik.md`. Semuanya harus terisi sebelum latihan resmi:

- [ ] P1: `database/legacy/schemes.php` (batas dana, anggota, durasi skema aktif).
- [ ] P2: `database/legacy/rules.php` bagian `fix` (tiga pasangan NIDN ganda).
- [ ] P4: salinan storage v1 (langkah rsync di bawah). Latihan pertama dengan storage asli adalah uji pertama kecepatan
      salin file dan pemeriksaan `rekonsiliasi-file` (FileManifest): semua latihan sejauh ini memakai storage kosong.
- [ ] P9: `database/legacy/period_dates.php`. Templat dibuat dari periode aktif **dump terakhir**; isi dari kalender LPPM.
- [ ] P12 s.d. P14: baca dan jawab (keputusan builder yang boleh dibalik).
- [ ] B33 diselesaikan atau diterima pemilik (10 file buku v1 di luar `private/` ditolak aturan jalur; catatan terpusat
      `docs/plans/2026-11-11-fase-reuse-catatan-bug.md`).
- [ ] Jadwal penutupan v1 sudah diumumkan ke pengguna jauh hari (langkah 1 hari pindah).

Menyiapkan salinan data di VM staging (di luar checkout, mis. `/srv/migrasi-v1/`). `mysqldump` dijalankan di server v1,
hasilnya lalu disalin ke VM; `scp` dan `rsync` dijalankan di VM:

```bash
mysqldump --single-transaction --routines <db-v1> > simpas.sql                    # di server v1
scp <user>@<server-v1>:simpas.sql /srv/migrasi-v1/simpas.sql                       # di VM
rsync -a --delete <user>@<server-v1>:/path/simpas/storage/app/private/ /srv/migrasi-v1/storage-v1/private/   # di VM
```

## B. Latihan di staging

Dari akar checkout di VM staging, sesudah `deploy.sh`:

```bash
scripts/staging/migrate-v1.sh /srv/migrasi-v1/simpas.sql /srv/migrasi-v1/storage-v1
```

Skrip meminta ketik ulang `SITE_HOST`, lalu: situs masuk perawatan dengan rahasia acak, worker `queue` dan `scheduler`
berhenti, storage dikosongkan, database dibuat segar (`migrate:fresh` dan `ReferenceDataSeeder`), dump dipulihkan ke container
v1, lalu `legacy:profile`, `legacy:migrate`, dan `legacy:verify`. Container v1 dibuang di akhir.

Hasilnya:

- Durasi per tahap: `storage/app/private/legacy-migration/durasi-<waktu>.txt`.
- Laporan migrasi dan pemeriksaan: `storage/app/private/legacy-migration/migrasi-<waktu>.md` dan `verifikasi-<waktu>.md`.
- URL bypass `https://<SITE_HOST>/<rahasia>` untuk membuka situs yang masih dalam perawatan (uji pemilik, P5). Dicetak
  segera sesudah tahap perawatan, dan sekali lagi di ringkasan akhir.

Skrip **tidak** menyalakan situs atau worker, juga saat gagal. Kode keluar bukan 0 bila ada tahap gagal atau verifikasi
menemukan masalah.

**Tahap gagal.** Skrip berhenti di tahap itu dan mencetak `Tahap gagal: <tahap>`, berkas durasi, path laporan, dan URL bypass.
Situs tetap dalam perawatan dan worker tetap mati. Bila URL bypass tidak bisa dibuka (mis. tahap perawatan sendiri yang gagal),
pasang ulang perawatan dengan rahasia baru: `docker compose -f docker-compose.staging.yml exec -T app php artisan down
--secret=<rahasia>`. Perbaiki penyebabnya lalu jalankan skrip lagi. Pada hari pindah **jangan** menjalankan `artisan up`
sesudah tahap gagal: v2 hanya dibuka pada keputusan go (bagian C langkah 7).

Ulangi (dump dan storage boleh sama) sampai laporan pemeriksaan bersih dan durasi stabil. Setidaknya satu latihan memakai dump
dan salinan storage yang diambil dengan prosedur hari pindah yang sama persis (langkah 2 dan 3 di bawah). Hanya sesudah
**latihan** (bukan pada hari pindah, dan bukan pada no-go), staging boleh dinyalakan lagi secara manual bila perlu:

```bash
docker compose -f docker-compose.staging.yml exec -T app php artisan up
docker compose -f docker-compose.staging.yml start queue scheduler
```

Tuntas bila: laporan bersih, P5 (cek login satu akun nyata lewat URL bypass) tercatat, durasi total diketahui sehingga jendela
penutupan v1 bisa diumumkan.

## C. Hari pindah

Dijalankan dari akar checkout VM produksi/staging yang ditunjuk, kecuali disebut lain.

0. **Berkas tanggal monev.** Pemilik atau admin LPPM memastikan `database/legacy/period_dates.php` terisi untuk semua periode
   aktif (P9), dan P1, P2 sudah terisi. Tanpa itu migrasi berhenti dengan daftar id.
1. **Umumkan penutupan** ke pengguna jauh hari: jadwal dan perkiraan lama (dari durasi latihan).
2. **v1 masuk perawatan** di server v1; tidak ada tulisan baru sesudah ini:

   ```bash
   php artisan down        # di server v1
   ```

3. **Dump final dan rsync final** (prosedur sama persis dengan latihan):

   ```bash
   mysqldump --single-transaction --routines <db-v1> > simpas.sql                    # di server v1
   scp <user>@<server-v1>:simpas.sql /srv/migrasi-v1/simpas.sql                       # di VM
   rsync -a --delete <user>@<server-v1>:/path/simpas/storage/app/private/ /srv/migrasi-v1/storage-v1/private/   # di VM
   ```
4. **Database v2 dibuat segar dan migrasi dijalankan:**

   ```bash
   scripts/staging/migrate-v1.sh /srv/migrasi-v1/simpas.sql /srv/migrasi-v1/storage-v1
   ```

   Skrip menjalankan `legacy:profile` dan `legacy:migrate` serta menyalakan perawatan v2 dan mematikan worker.
5. **Rekonsiliasi, pemeriksa invarian, dan uji pemilik.** `legacy:verify` sudah dijalankan skrip; baca
   `verifikasi-<waktu>.md`. Pemilik menguji lewat URL bypass yang dicetak skrip (login satu akun nyata, buka beberapa pengajuan,
   luaran, pengumuman). Operator menerima daftar tindak lanjut: status menggantung (sekitar 69) dan review yang harus dibuka
   ulang (sekitar 9).
6. **Go / no-go** oleh pemilik.
7. **Go: buka v2.** v1 tetap hidup **read-only** di alamat terpisah selama masa transisi sebagai rujukan, lalu dimatikan.

### Go: perintah langkah 7

```bash
docker compose -f docker-compose.staging.yml exec -T app php artisan up
docker compose -f docker-compose.staging.yml start queue scheduler
```

Lalu: arahkan pengguna ke v2, pindahkan v1 ke alamat terpisah dengan akses hanya-baca, dan catat waktu go di
`docs/plans/keputusan-pemilik.md`.

### No-go

- v1 dinyalakan lagi seperti semula (di server v1: `php artisan up`). Tidak ada yang hilang karena v1 tidak pernah disentuh.
- v2 tetap dalam perawatan (jangan jalankan `artisan up`); worker tetap mati.
- Catat penyebabnya, perbaiki, dan jadwalkan latihan ulang (bagian B).

## D. Pembersihan (desain §6.9)

Sesudah go, atau sesudah no-go yang tidak akan diulang dalam waktu dekat:

```bash
rm -f /srv/migrasi-v1/simpas.sql
rm -rf /srv/migrasi-v1/storage-v1
docker compose -f docker/legacy-migration/compose.yml down -v
```

Pastikan tidak ada dump atau salinan storage v1 di tempat lain (cadangan, folder unduhan, repo). Laporan migrasi hanya memuat
id dan nama tabel, bukan data pribadi; boleh disimpan untuk penelusuran.

## Uji skrip

Skrip latihan diuji dengan `docker` palsu (tidak menyentuh Docker sungguhan, tidak termasuk `composer run quality`):

```bash
bash tests/scripts/migrate-v1-test.sh
```
