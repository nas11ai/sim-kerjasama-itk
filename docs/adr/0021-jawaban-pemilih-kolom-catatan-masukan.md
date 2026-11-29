# 0021 — Jawaban pemilih kolom disimpan sebagai catatan masukan, kolom tetap sumber kebenaran

**Status:** Diterima
**Tanggal:** 2026-11-29
**Mengubah:** [ADR 0005](0005-scheme-selector-writes-to-column.md) (kalimat "Tidak ada baris `form_field_responses` untuk skema")
**Keputusan pemilik:** B35, didelegasikan ke builder 2026-11-29 ("aku percayakan padamu")

## Konteks

ADR 0005 memindahkan skema dan TKT pengajuan ke kolom `form_submissions.scheme_id` / `.trl_id` dan menyatakan
tidak ada baris `form_field_responses` untuk field `scheme_selector` maupun `trl_selector`. BR-SCH-09 di
`docs/requirement-analysis/ddd/supporting/04_scheme.md` ikut berbunyi "tidak pernah ke `form_field_responses`".

Kode yang berjalan sejak wizard pengajuan dibangun berbeda dari itu. Wizard menyimpan pilihan pengguna sebagai
jawaban field (seperti field lain, supaya draf bisa dilanjutkan dan validasi wajib-isi BR-FE-11 berlaku seragam),
lalu `SyncSchemeSelection` menyalinnya ke kolom. Migrasi v1 (MIG-3, sejak latihan MIG-5) menulis hal yang sama,
karena field Skema yang wajib di Form v1 tanpa jawaban membuat pengajuan hasil migrasi gagal cek kelengkapan.
Komentar `FieldLabelSnapshot` dan `ReadableSubmissionAnswers` yang mengutip BR-SCH-09 ("field pemilih kolom tidak
punya jawaban") karenanya menyesatkan.

## Keputusan

Kolom `scheme_id` / `trl_id` adalah **satu-satunya sumber kebenaran**: setiap aturan (batas dana BR-BUD-01, batas
anggota BR-SM-06, BR-SM-01, BR-RO-02 lewat skema) dan setiap tampilan membaca kolom. Jawaban pemilih di
`form_field_responses` **boleh tersimpan** sebagai catatan masukan wizard dan hanya dibaca untuk disalin ke kolom
(`ColumnSelectorAnswer` → `SyncSchemeSelection`). Tampilan jawaban form tidak menampilkan field pemilih: nilainya
dibaca dari kolom.

BR-SCH-09 ditulis ulang sesuai keputusan ini (DDD Scheme v2.6 → v2.7). Kode tidak berubah.

## Konsekuensi

- Dua salinan ada, tetapi arah alirnya satu (jawaban → kolom) dan tidak ada yang membaca jawaban untuk aturan,
  jadi selisih keduanya tidak pernah mengubah perilaku. Kolom menang.
- Index BR-SM-01 dan semua kueri tetap memakai kolom, seperti ADR 0005.
- Komentar yang mengutip BR-SCH-09 menyebut alasan yang benar: field pemilih tidak ditampilkan karena nilainya
  dibaca dari kolom, bukan karena tidak punya jawaban.

## Alternatif yang ditolak

**Membalik kode supaya jawaban pemilih tidak pernah disimpan.** Wizard harus menangani field pemilih di luar jalur
jawaban (draf, wajib-isi, kelengkapan BR-FE-11), dan migrasi v1 harus melonggarkan cek kelengkapan untuk field
wajib. Banyak kode berisiko demi menghapus salinan yang tidak pernah dibaca aturan.

**Menjadikan jawaban sumber kebenaran.** Mengulang masalah yang diselesaikan ADR 0005 (tanpa FK, BR-SM-01 tidak bisa
ditegakkan database).
