# 0020 — Migrasi v1 menulis keadaan akhir tanpa `transitionTo()`

**Status:** Diterima
**Tanggal:** 2026-11-23
**Mengubah:** [ADR 0017](0017-vacuous-approval-only-when-configured.md) (hanya untuk pengajuan hasil migrasi yang sudah diputus di v1; ADR 0017 sendiri sudah digantikan [ADR 0018](0018-review-outcome-at-round-end-operator-approves.md), pengecualian ini mengikuti aturan "fase `needs_review` tanpa reviewer tetap SUBMITTED")
**Desain:** [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) (§4, §5 butir 7, §6.1, §7)
**Peta rencana:** [`docs/plans/2026-11-23-migrasi-v1-roadmap.md`](../plans/2026-11-23-migrasi-v1-roadmap.md)

## Konteks

Data produksi SIMPAS v1 harus bisa dilanjutkan penuh di v2 (keputusan pemilik 2026-11-22),
termasuk pengajuan yang sudah Disetujui, Ditolak, atau sedang berjalan. Aturan repo ini:
status hanya berubah lewat `transitionTo()`, dan setiap perubahan lewat Action, event, dan
notifikasi v2.

Migrasi tidak mengubah status. Ia menulis **rekaman historis baru** yang keadaan akhirnya
sudah diketahui, dengan timestamp asli v1. Memutarnya lewat Action v2 tidak mungkin: v1
tidak menyimpan putaran review dan keputusan Operator yang dibutuhkan Action v2.

## Keputusan

1. **Pengecualian `transitionTo()` hanya untuk `app/LegacyMigration/`.** Kode di sana boleh
   menulis `status` langsung ke keadaan akhir. Di luar direktori itu aturan tetap berlaku.
2. **Migrasi tidak memicu efek samping v2 (desain §6.1).** Jaminannya ada dua lapis, dan
   hanya lapis pertama yang dipaksakan kode:
   - `MigrationRunner` menjalankan tiap langkah di dalam `Model::withoutEvents()` dan satu
     transaksi. Ini hanya membungkam **event model Eloquent** (observer dan hook `creating`,
     `saved`, dan sejenisnya), bukan `event()`, listener domain event, Notification, mail,
     atau job antrean.
   - Karena itu langkah migrasi hanya menulis lewat query builder atau Eloquent dan **tidak
     pernah memanggil Action, `event()`, atau Notification**. Review menolak langkah yang
     melanggarnya. Dengan begitu tidak ada email ke pengguna.

   Akibatnya hook `creating` model (nilai bawaan, slug, dan sejenisnya) tidak berjalan:
   langkah harus mengisi sendiri kolom yang biasanya diisi hook itu.
3. **Pemeriksa invarian jadi pagar pengaman.** Sesudah migrasi, pemeriksa menguji hasilnya
   terhadap business rule v2 dan harus lolos. Satu pengecualian atas
   [ADR 0017](0017-vacuous-approval-only-when-configured.md): aturan "fase `needs_review`
   tanpa reviewer tetap SUBMITTED" tidak diterapkan pada pengajuan hasil migrasi yang sudah
   diputus di v1 (169 Disetujui dan 11 Ditolak tanpa penugasan reviewer). Keputusannya sah di
   v1 dan tidak dibuka ulang.
4. **Pengecualian BR-SM-01 lewat `form_submissions.legacy_id`.** Kolom baru (nullable, id
   pengajuan v1) ditambahkan di MIG-3, dan index parsial
   `one_active_submission_per_period_scheme` ditambah syarat `legacy_id IS NULL`. Tujuh belas
   kasus pengajuan ganda v1 masuk apa adanya; pengajuan baru (tanpa `legacy_id`) tetap
   terkena aturan penuh. Kolom ini juga mempermudah penelusuran dari layar tanpa join ke
   `legacy_id_maps`.
5. **Hanya ke database kosong.** `legacy:migrate` menolak jalan bila `legacy_id_maps` atau
   `form_submissions` sudah berisi baris. Mengulang berarti membuang dan membuat ulang
   database, bukan upsert. Karena itu perintahnya punya `--until=<langkah>` (jalankan dari
   awal sampai langkah itu), bukan `--only` seperti di desain: menjalankan satu langkah saja
   butuh hasil langkah sebelumnya di target, dan target yang berisi ditolak.

## Konsekuensi

- Aturan di `AGENTS.md` ("status hanya berubah lewat `transitionTo()`") mendapat satu
  pengecualian yang terbatas pada `app/LegacyMigration/`. Review harus menolak pemakaian
  pola ini di tempat lain.
- Migrasi cepat, riwayat tanggal utuh, dan bisa diulang dengan membuang database.
- Kebenaran hasil bergantung pada pemeriksa invarian dan laporan temuan; migrasi tidak
  menjamin sendiri bahwa keadaan akhir itu dapat dicapai lewat Action v2.
- Laporan migrasi tidak memuat nilai sumber, hanya nama tabel/kolom, id, dan hitungan.
- MIG-3 menambah migrasi skema (`legacy_id` dan index) yang menyentuh BR-SM-01.

## Alternatif yang ditolak

**B. Putar ulang riwayat lewat Action v2.** Hasilnya dijamin sah, tapi v1 tidak menyimpan
data yang dibutuhkan Action v2 (putaran review, keputusan Operator menurut
[ADR 0018](0018-review-outcome-at-round-end-operator-approves.md)). Banyak pengajuan akan
gagal diputar, butuh jam palsu dan pemadaman notifikasi, dan lambat. Masalah intinya tidak
bisa diselesaikan dengan kode.

**C. Campuran: A untuk yang selesai, B untuk yang berjalan.** Dua mesin berarti dua kali
kerja dan dua sumber bug, dan pengajuan berjalan justru yang paling rawan gagal diputar.
