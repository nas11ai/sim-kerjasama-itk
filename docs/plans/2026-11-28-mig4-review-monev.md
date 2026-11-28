# MIG-4 Review & Monev: Rencana Implementasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `php artisan legacy:migrate` memindahkan Form Evaluasi v1 (proposal dan monev), penugasan reviewer, lembar penilaian, catatan revisi dan perbaikan, putaran review, laporan monev, dan penilaian monev v1, lalu menulis daftar tindak lanjut operator, sehingga reviewer melihat penilaiannya dan monev berjalan di periode aktif.

**Architecture:** Delapan `Step` baru didaftarkan sesudah langkah MIG-3. Form Evaluasi v1 dibangkitkan dari data (`app/LegacyMigration/Evaluations/`) sebagai Form Evaluasi berversi yang sudah terbit dan ditautkan ke langkah Form v1 lewat `step_evaluation_forms`. Rekaman review dan monev ditulis dalam keadaan akhirnya (ADR 0020) lewat query builder (`Reviews/`, `Monev/`). Putaran review diturunkan dari keadaan v2 yang sudah tertulis, bukan dari v1.

**Tech Stack:** Laravel 13, PHP 8.4, PostgreSQL (target), MariaDB 10.11 (sumber), SQLite (fixture test), Pest.

**Spec:** [`docs/design/2026-11-22-migrasi-data-v1-design.md`](../design/2026-11-22-migrasi-data-v1-design.md) §5 butir 5, 8, 9, §6.2 langkah 6–7, §6.4 (monev), §6.5, §6.8 langkah 5 · [ADR 0018](../adr/0018-review-outcome-at-round-end-operator-approves.md) · [ADR 0019](../adr/0019-fase-template-jadwal-periode-form-evaluasi-berversi.md) · [ADR 0020](../adr/0020-migrasi-v1-menulis-keadaan-akhir.md) · DDD [`02_review.md`](../requirement-analysis/ddd/core/02_review.md), [`02_monev.md`](../requirement-analysis/ddd/supporting/02_monev.md) · Peta: [`2026-11-23-migrasi-v1-roadmap.md`](2026-11-23-migrasi-v1-roadmap.md) · Rencana sebelumnya: [`2026-11-28-mig3-form-periode-pengajuan.md`](2026-11-28-mig3-form-periode-pengajuan.md) · Carry-over: B30, B31 di [`2026-11-11-fase-reuse-catatan-bug.md`](2026-11-11-fase-reuse-catatan-bug.md)

## Fakta dari dump (2026-11-28, hanya hitungan)

| Hal | Temuan | Akibat di rencana |
| --- | --- | --- |
| Arti tabel review v1 | `reviewer_submission_revisions` (4.833) = kursi reviewer per pengajuan; `submission_evaluations` (57.757) = satu skala terpilih per indikator per kursi; `submission_revisions` (4.814) = catatan revisi reviewer per kursi, nomor "Revisi ke-N" disimpan sebagai status baris yang sama; `revision_fixes` (722) = unggahan proposal perbaikan oleh pengusul | Kursi → `submission_reviewers`, skor → lembar penilaian, catatan → `review_summaries`, perbaikan → balasan pengusul di ulir catatan. |
| Kursi | 38 pasangan (pengajuan, orang) ganda (41 baris lebih) sesudah reviewer v1 per tahun digabung per orang (MIG-2); 1.522 kursi tanpa evaluasi; 12 kursi reviewer yang juga anggota pengajuan | Digabung; kursi tanpa evaluasi di pengajuan yang sudah diputus `not_required`; konflik masuk tindak lanjut operator. |
| Komponen evaluasi | Per jenis, komponen "Tidak Aktif" (dipakai 2021–2025) dan "Aktif" (sejak Maret 2026) tidak pernah tercampur dalam satu kursi; BIMA punya komponen per skema (53, 55, 56 dipakai); Penelitian Kemitraan dan Pengmas Kemitraan 2026 tanpa komponen | Satu Form Evaluasi per jenis, satu versi per generasi komponen. |
| Skor | 41.969 skor menunjuk komponen tidak aktif, 2.770 skala tidak aktif atau terhapus; 92 (kursi, indikator) punya lebih dari satu skala; 6 indikator punya nilai skala kembar; label indikator sampai 686 karakter, definisi skala sampai 248 (kolom v2 191) | Opsi lama tetap ada (dihapus lunak); skala terakhir menang; label dipotong, teks utuh di `description`. |
| Catatan revisi | Terkirim 2.958 (11 tanpa teks), draf 69, baris kosong tanpa status/teks/file 1.145; 1.750 file; 4 kursi dengan lebih dari satu catatan | Draf dan baris kosong tidak dipindah dan dilaporkan. |
| Perbaikan | 722, semuanya oleh pengusul, semuanya terkirim dengan file sesudah; `file_path_before` selalu kosong; menunjuk catatan **terbaru** pengajuan, yang bisa berupa baris kosong | Balasan dipasang ke catatan yang dipindah terbaru bila catatan rujukannya tidak dipindah. |
| Pengajuan berjalan | Periode aktif: Menunggu Persetujuan terkirim 2, Sedang Direvisi 3, Telah Direvisi 4 (= ±9 desain). Periode tertutup: 10, 54, 5 (= ±69) | Daftar tindak lanjut operator. |
| Monev v1 | 2.904 baris `submission_monevs` (Lolos 1.327, Tidak Lolos 998, Belum Dimonev 99, Sudah Dimonev 426, Monev Diubah 54), semua bereviewer; 2.203 reviewer monev bukan reviewer proposal; 2 baris pada pengajuan yang belum disetujui; 2 baris tanpa kuesioner untuk jenisnya; 6 reviewer monev juga anggota | Satu kursi per baris pada laporan anak. |
| Kuesioner | 39 `questionnaire_forms` per (jenis, monev), sebagian berversi (`version`, `parent_id`); v1 memakai versi terbaru per `monev_id`; 30 dipakai jawaban; 1.178 pertanyaan (Text 299, Radio 653, Checkbox 226) | Satu Form Evaluasi per (jenis, monev), satu versi per kuesioner. |
| Jawaban | 48.112; Radio menyimpan teks pilihan (4 tidak cocok); Checkbox dipisah `;` dan/atau tersebar di beberapa baris; 110 (baris monev, pertanyaan) Text/Radio bertumpuk; 52 baris monev menjawab dua versi; 30 jawaban di kuesioner jenis lain | Checkbox → larik JSON; versi lama jadi riwayat (`superseded_at`). |
| Status monev tanpa jawaban | Lolos 54, Tidak Lolos 166 | Lembar hanya berisi "Hasil Monev". |
| File laporan | 13.261 baris `submission_additional_files` (13.235 file, 10 URL, 16 kosong); 116 pasangan (pengajuan, jenis file) ganda; 5 baris pada pengajuan yang belum disetujui; pasangan (pengajuan, siklus) dengan baris monev tanpa file 152, file tanpa baris monev 95 | Laporan anak terkirim bila punya isian; file terbaru per field menang. |
| `monevs.is_active` | 12 dari 18 aktif; beberapa monev aktif sekaligus di satu jenis dan persen (mis. Pengabdian 70: #9, #11, #14, #16) | Hanya Form Evaluasi monev terbaru per langkah yang wajib. |

## Prasyarat pemilik

Ditambahkan ke [`keputusan-pemilik.md`](keputusan-pemilik.md) di Task 9, tidak menghalangi kerja:

1. **P11 Keputusan builder MIG-4** (daftar di bawah), boleh dibalik. Butir 1 menyimpang dari bunyi desain §5 butir 9 dan disebut paling atas.

## Keputusan builder (dicatat di README dan P11; pemilik boleh membalik)

1. **Putaran untuk review berjalan ditulis**, mengikuti aturan backfill rilis P1 (`2026_11_11_200000_backfill_review_rounds`). Desain §5 butir 9 meminta operator membuka putaran manual, tetapi v2 tidak punya aksi operator untuk itu, dan pengajuan tanpa putaran tidak pernah siap diputuskan (`DecisionReadiness`). Yang ditulis bukan rekonstruksi riwayat v1: satu putaran penilaian berjalan untuk Menunggu Persetujuan, putaran pemeriksaan berjalan untuk Telah Direvisi. Pengajuannya tetap masuk daftar tindak lanjut.
2. **Form Evaluasi proposal:** satu per jenis v1 yang punya komponen, judul `"Evaluasi Proposal {jenis} (v1)"`. Versi 1 = komponen Tidak Aktif, versi berikutnya = komponen Aktif (jenis yang hanya punya satu kelompok: satu versi). Satu field radio per indikator. Field wajib bila komponen dan indikatornya Aktif dan versinya hanya memuat satu skema; komponen BIMA per skema masuk satu versi, label diberi akhiran nama skema, semua tidak wajib.
3. **Opsi skala:** label `"{nama_skala} ({nilai_skala}): {definisi}"`; `value` = `nilai_skala` bila semua nilai di indikator itu berbeda, selain itu kosong (label menjadi nilai). Skala Tidak Aktif atau terhapus menjadi opsi terhapus lunak, sehingga jawaban lama tetap terbaca tetapi tidak ditawarkan.
4. **Form Evaluasi monev:** satu per (jenis, monev v1), judul `"Evaluasi {monev} {jenis} (v1)"`, versi = kuesioner urut (`version`, `id`). Ditautkan ke langkah siklusnya (persen nama monev). Aktif mengikuti `monevs.is_active`; di tiap langkah hanya Form monev aktif ber-id terbesar yang wajib, supaya reviewer siklus baru hanya mendapat satu lembar wajib.
5. **Hasil Monev:** setiap versi Form monev diakhiri field radio `"Hasil Monev (v1)"` (Lolos, Tidak Lolos), tidak wajib, deskripsi `"Keputusan admin LPPM di SIMPAS v1. Tidak menghentikan siklus berikutnya."` (desain §5 butir 5).
6. **Kursi:** satu per (pengajuan, reviewer v2); dari baris ganda menang yang evaluasinya paling baru, lalu id terkecil. `evaluation_status`: `completed` bila ada lembar; `not_required` bila tidak ada lembar dan pengajuan Disetujui atau Ditolak; selain itu `pending`. Semua `active`.
7. **Lembar:** satu lembar terkirim per versi yang dijawab; lembar versi lama mendapat `superseded_at` = waktu dibuat lembar sesudahnya (BR-REV-19). `submitted_at` = jawaban terakhir. Versi dipaku per (periode, langkah, Form): versi bernomor terbesar yang punya lembar, `pinned_at` = lembar pertama (BR-REV-18).
8. **Catatan:** hanya catatan terkirim yang dipindah. `open` bila pengajuan Perlu Revisi atau Dikirim Ulang, selain itu `resolved`. Catatan tanpa teks memakai `"Catatan revisi dari SIMPAS v1 tanpa teks."`.
9. **Perbaikan:** balasan pengusul berteks `"Perbaikan proposal diunggah di SIMPAS v1."` dengan file perbaikan sebagai lampiran, ditambah entri audit kirim ulang (linimasa peneliti). Proposal terkini sudah menjadi isian (MIG-3).
10. **Putaran pengajuan yang sudah diputus atau Perlu Revisi:** putaran 1 penilaian selesai (hasil `needs_revision` bila ada catatan, selain itu `ready`); pengajuan diputus yang punya catatan mendapat putaran 2 pemeriksaan selesai `ready`. Semua peserta Selesai.
11. **Laporan monev:** satu laporan anak per (pengajuan, siklus) yang punya baris monev atau file. Terkirim bila punya minimal satu isian; tanggal kirim = file terakhir yang dipakai (entri audit `MonevCycles::REPORT_SUBMITTED_AUDIT`, B30 d); `cycle_opened_at` = kejadian pertama siklus itu. File ganda per field: terbaru menang. Monev dan file pada pengajuan yang belum disetujui tidak dipindah (BR-MON-01).
12. **Form monev tanpa field** (B30 c) boleh dikirim apa adanya; tidak ada field tambahan. Hari ini tidak terjadi.
13. **Konflik kepentingan v1** (reviewer juga pengusul atau anggota aktif) dipindah apa adanya dan masuk daftar tindak lanjut; keputusan v1 tidak dibuka ulang.

## Global Constraints

- Semua constraint MIG-1 s.d. MIG-3 tetap berlaku: sumber hanya dibaca; logika di `app/LegacyMigration/`; tanpa `@phpstan-ignore`, baseline, `assert()`, inline `@var`, cast pembungkam; tanpa cabang `app()->environment('testing')`; **tanpa data pribadi** di repo, laporan, log, pesan exception (hanya tabel, kolom, id, kode, hitungan); dump dan storage v1 tidak pernah di-commit.
- ADR 0020 butir 2: langkah **tidak pernah** memanggil Action, `event()`, Notification, atau `Model::create()`. Tulis lewat `DB::table()`. Action dan kueri `ChangesNoState` boleh dipanggil di test, tidak di langkah.
- Setiap langkah: hormati `RuleBook` (`RuleSkip::applies()` lalu `$context->rules->apply()`), satu `RowCount` per pasangan tabel, arsipkan **sekali** setiap tabel sumber yang dibacanya. Sudah diarsip langkah lain, **jangan** diarsip ulang: `reviewers`, `reviewer_roles`, `reviewer_statuses` (MIG-2); `file_types`, `file_type_formats`, `monevs`, `submissions` (MIG-3).
- Rujukan ke baris induk yang tidak dimigrasikan → `orphan_reference`, baris dilewati; pakai `IdMap::find()`, bukan `require()`.
- Waktu v1 adalah UTC: `LegacyRow::utcDateTime()`.
- Teks tampil ke pengguna (judul Form, label, catatan pengganti) tanpa "—"; label ≤ 191 lewat `ColumnText::fit()`.
- Nama langkah: `evaluasi-proposal-v1`, `evaluasi-monev-v1`, `review`, `revisi`, `putaran`, `laporan-monev`, `penilaian-monev`, `tindak-lanjut`.
- Ambang kualitas keras (`quality-budget.txt`): file PHP ≤ 200 baris, method ≤ 40 baris, kompleksitas ≤ 8, ≤ 4 parameter, ≤ 4 `return`. Pecah kelas pembantu di `app/LegacyMigration/{Evaluations,Reviews,Monev}/`.
- Komentar business rule menyebut kodenya.
- Commit: subjek satu baris pendek, **tanpa** trailer `Co-Authored-By`.
- TDD wajib: setiap task menempelkan keluaran RED sebelum implementasi. Nama helper Pest global diberi awalan nama berkasnya (helper global bertabrakan antarberkas).
- Worktree: `vendor/` disalin (`cp -a`), `.env` disalin, `node_modules` boleh symlink. Sebelum phpstan/pest: `free -m` ≥ 3 GB available, satu langkah berat sekali jalan, watchdog MemAvailable < 500 MB yang mematikan container.
- `$PEST` (dijalankan dari worktree):
  ```bash
  docker run --rm --network host --name mig4-pest -v /home/nas11ai/projects/valtech/sim-kerjasama-itk:/home/nas11ai/projects/valtech/sim-kerjasama-itk \
    -w "$PWD" -u "$(id -u):$(id -g)" -e DB_PORT=5433 \
    -e DB_PASSWORD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" -e APP_URL=http://localhost \
    simpas-ci:8.4 ./vendor/bin/pest
  ```
  Database test = database dev pemilik; setelah gate tawarkan `migrate:fresh --seed` + `db:seed --class=EndToEndFlowSeeder`.

## Review Focus

1. **Review berjalan macet.** Pengajuan Menunggu Persetujuan atau Telah Direvisi di periode aktif harus bisa dilanjutkan: reviewer menekan Selesai, lalu pengajuan siap diputuskan operator. Dipaku di Task 6.
2. **Siklus monev II terkunci selamanya.** Induk Disetujui dengan laporan Monev I terkirim dan dinilai Lolos harus membuka Monev II menurut tanggal periode, bukan `Locked`. Dipaku di Task 8.
3. **Reviewer siklus baru mendapat semua kuesioner v1.** Reviewer yang ditugaskan operator pada langkah monev Form v1 hanya mendapat satu lembar wajib. Dipaku di Task 3.
4. **Skor bocor ke peneliti.** Peneliti tidak melihat skor pengajuan v1 yang masih Menunggu Persetujuan (BR-REV-12), tetapi melihatnya begitu Disetujui. Dipaku di Task 4.
5. **Pilihan checkbox berkoma terpecah.** Pilihan v1 yang teksnya memuat koma tampil utuh, satu pilihan, di lembar monev. Dipaku di Task 8.

---

## File Structure

| File | Tanggung jawab |
| --- | --- |
| `app/LegacyMigration/FormsV1/FileTypeLabels.php` (baru); `FormsV1/{TypeUsage,FormV1Structure,V1Blueprint}.php`, `Submissions/{SubmissionLookups,SubmissionTimes,StudentRows}.php`, `FormsV1/FormV1Anchor.php`, `Periods/PeriodNames.php` (ubah) | Sisa MIG-3 (B30 a, B31 a–d); `V1Blueprint::cycleOf()`; label field monev di `FormV1` |
| `app/LegacyMigration/Report/FindingCode.php`, `app/Actions/FormSubmission/ResubmitFormSubmission.php` (ubah) | Kode temuan baru; konstanta deskripsi audit kirim ulang |
| `app/LegacyMigration/Evaluations/{EvaluationField,EvaluationOption,EvaluationFormWriter}.php` | Penulis Form Evaluasi berversi yang terbit |
| `app/LegacyMigration/Evaluations/{ProposalBlueprint,ProposalVersion,ProposalIndicator}.php`, `Steps/MigrateProposalEvaluations.php` | Langkah `evaluasi-proposal-v1` |
| `app/LegacyMigration/Evaluations/{MonevBlueprint,MonevEvaluation,MonevVersion,MonevQuestion,MonevForms}.php`, `Steps/MigrateMonevEvaluations.php` | Langkah `evaluasi-monev-v1` |
| `app/LegacyMigration/Reviews/{ReviewSeats,Seat,ResponseGroups,CohortPins,ProposalScores}.php`, `Steps/MigrateReviews.php` | Langkah `review` |
| `app/LegacyMigration/Reviews/{ResubmitAudit,FixTargets}.php`, `Steps/MigrateRevisions.php` | Langkah `revisi` |
| `app/LegacyMigration/Reviews/{RoundPlan,RoundWriter}.php`, `Steps/MigrateReviewRounds.php` | Langkah `putaran` |
| `app/LegacyMigration/Monev/{ReportCycles,ReportCycle,ReportAnswers,MonevReportAudit}.php`, `Steps/MigrateMonevReports.php` | Langkah `laporan-monev` |
| `app/LegacyMigration/Monev/{MonevSeats,MonevAnswers}.php`, `Steps/MigrateMonevScores.php` | Langkah `penilaian-monev` |
| `app/LegacyMigration/Steps/MigrateOperatorFollowUps.php`, `StepRegistry.php` (ubah) | Langkah `tindak-lanjut`; urutan langkah |
| `tests/...` | Test per task + `ReviewMonevMigrationTest` ujung ke ujung |
| `docker/legacy-migration/README.md`, roadmap, catatan terpusat, `keputusan-pemilik.md` (ubah) | Dokumentasi |

---

### Task 1: Sisa MIG-3 dan fondasi kecil

**Files:**
- Create: `app/LegacyMigration/FormsV1/FileTypeLabels.php`
- Modify: `app/LegacyMigration/FormsV1/{TypeUsage,FormV1Structure,FormV1,V1Blueprint,FormV1Anchor}.php`, `app/LegacyMigration/Steps/MigrateFormsV1.php`, `app/LegacyMigration/Submissions/{SubmissionLookups,SubmissionTimes,StudentRows}.php`, `app/LegacyMigration/Periods/PeriodNames.php`, `app/LegacyMigration/Report/FindingCode.php`, `app/Actions/FormSubmission/ResubmitFormSubmission.php`
- Test: `tests/Feature/LegacyMigration/FormsV1/FileTypeLabelsTest.php`, `tests/Feature/LegacyMigration/FormsV1/V1BlueprintTest.php`, `tests/Feature/LegacyMigration/Steps/{MigrateFormsV1Test,MigratePeriodsTest,MigrateSubmissionsTest,MigrateStudentMembersTest}.php`

**Interfaces:**
- Produces:
  - `FileTypeLabels::of(iterable<LegacyRow> $fileTypes): array<int, string>`: label = `trim(nama)`; nama ter-trim yang muncul lebih dari sekali mendapat akhiran `" (v1 #<id>)"`. Dipakai `TypeUsage::read()` (label `FileTypeField`) **dan** `FormV1Structure::monevFields()` sehingga penulis dan pembaca sepakat (B30 a). Langkah `form-v1` melaporkan setiap label berakhiran sebagai `DerivedValue` pada `file_types`.
  - `V1Blueprint::cycleOf(int $percent): ?int`: siklus untuk persen 70/100 di jenis itu.
  - `FormV1::$monev[$cycle]['labels']`: `list<array{form_field_id:int, type:string, label:string, options:list<never>}>` Form monev itu, bentuk sama dengan `FormV1::$labels` (BR-FE-35).
  - `FindingCode::UnsentDraft = 'unsent_draft'` ("Draf belum dikirim, tidak dipindah"), `FindingCode::EmptyRow = 'empty_row'` ("Baris tanpa isi, tidak dipindah"), `FindingCode::OperatorFollowUp = 'operator_follow_up'` ("Tindak lanjut operator").
  - `ResubmitFormSubmission::AUDIT_DESCRIPTION = 'Pengajuan dikirim ulang setelah revisi'`, dipakai Action itu sendiri (migration backfill rilis tidak diubah).

- [ ] **Step 1: Tulis test yang gagal**

```php
it('keeps file type labels apart when trimmed names repeat', function () {
    // file_types #3 " Logbook " dan #9 "Logbook", #4 "BAST"
    // → [3 => 'Logbook (v1 #3)', 9 => 'Logbook (v1 #9)', 4 => 'BAST']
});
it('resolves monev fields of repeated file type names back to their own field', function () {
    // MigrateFormsV1Test: dua jenis file bernama sama di satu siklus → FormV1Structure::forType(1)->monev[1]['fields']
    // memuat kedua id file type, masing-masing ke field berbeda; ids(DerivedValue) === [3, 9]
});
it('gives the cycle number of a percent', function () { /* jenis 70+100: cycleOf(100) === 2; jenis hanya 100: cycleOf(100) === 1, cycleOf(70) === null */ });
it('snapshots monev form labels', function () { /* monev[1]['labels'] == FieldLabelSnapshot bentuk yang sama, urut order */ });
it('[B31-a] applies the rule book to period rows used for submission times', function () {});
it('[B31-b] never dates a submission before the v1 form anchor', function () {
    // created_at kosong, open_time periode lebih tua dari jangkar → created_at = jangkar; Judul wajib baginya (BR-FE-11)
});
it('[B31-c] suffixes period names that collide after truncation', function () { /* dua nama 200 karakter berawalan 191 sama */ });
it('[B31-d] applies the rule book to the anchor and to study program rows', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi** perbaikan B31 sesuai kolom "Perbaikan" di catatan terpusat; `ResubmitFormSubmission` memakai konstantanya; kode temuan dengan label di atas.
- [ ] **Step 4: Jalankan test di atas dan seluruh `tests/Feature/LegacyMigration`** — PASS.
- [ ] **Step 5: Commit** — `fix(legacy): sisa review MIG-3 dan label jenis file kembar`

---

### Task 2: Penulis Form Evaluasi dan langkah `evaluasi-proposal-v1`

**Files:**
- Create: `app/LegacyMigration/Evaluations/{EvaluationField,EvaluationOption,EvaluationFormWriter,ProposalBlueprint,ProposalVersion,ProposalIndicator}.php`, `app/LegacyMigration/Steps/MigrateProposalEvaluations.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateProposalEvaluationsTest.php`

**Interfaces:**
- Consumes: `FormV1Structure::forType()->submitStepId`, `FormV1Anchor` (jangkar waktu), IdMap `schemes` (MIG-2), `ColumnText`.
- Produces:
  - `final readonly class EvaluationOption { public function __construct(public string $label, public ?string $value, public bool $retired) {} }`
  - `final readonly class EvaluationField { public function __construct(public string $type, public string $label, public ?string $description, public bool $required, public array $options /* list<EvaluationOption> */) {} }`
  - `EvaluationFormWriter`:
    - `form(string $title, CarbonImmutable $at): int` — deskripsi `"Dibangkitkan dari SIMPAS v1 untuk data hasil migrasi."`
    - `version(int $formId, int $number, CarbonImmutable $at): int` — `published_at` = `$at`, `published_by` kosong.
    - `field(int $versionId, int $order, EvaluationField $field, CarbonImmutable $at): array{field: int, options: list<int>}` — opsi `order` 1..n, opsi `retired` mendapat `deleted_at` = `$at`. Tipe field dibaca dari `field_types.name`; tidak ada → `MissingReferenceData`.
    - `attach(int $stepId, int $formId, int $order, bool $required, bool $active): void` — `step_evaluation_forms`.
  - `ProposalBlueprint::read(MigrationContext $context, ColumnText $text): array<int, list<ProposalVersion>>` (kunci = id jenis v1, hanya jenis yang punya komponen); `ProposalVersion(int $number, list<ProposalIndicator> $indicators)`; `ProposalIndicator(int $componentId, int $indicatorId, EvaluationField $field, list<int> $scaleIds /* sejajar options */)`. Keputusan builder 2–3; label opsi kembar sesudah dipotong mendapat akhiran `" (v1 #<id skala>)"`.
  - IdMap: `('submission_types', id, 'review_evaluation_forms')`, `('evaluation_components', id, 'review_evaluation_form_versions')`, `('evaluation_indicators', id, 'review_form_fields')`, `('scale_definitions', id, 'review_form_field_options')`.
  - Arsip `evaluation_components`, `evaluation_component_statuses`, `evaluation_indicators`, `evaluation_indicator_statuses`, `scale_definitions`, `scale_definition_statuses`. `RowCount` indikator → field dan skala → opsi.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('versions a type by component generation', function () {
    // jenis 1: komponen #2 Tidak Aktif, #28 Aktif → satu Form "Evaluasi Proposal Penelitian (v1)", versi 1 = indikator #2,
    // versi 2 = indikator #28, keduanya published_at = jangkar
});
it('attaches the form to the v1 submission step as required and active', function () {});
it('writes one radio field per indicator with the scale options', function () {
    // label "Excelent (6): Uraian terdiri dari ..."; value "6"; indikator dan komponen Aktif → is_required
});
it('keeps retired scales readable but not offered', function () { /* skala Tidak Aktif dan deleted_at → opsi deleted_at terisi */ });
it('leaves option values empty when an indicator repeats a scale value', function () {});
it('fits long indicator names and keeps the full text in the description', function () {
    // nama 686 karakter → label 191, description "{komponen}: {nama utuh}", ids(InvalidValue) memuat id indikator
});
it('puts per-scheme components in one optional version labelled by scheme', function () { /* BIMA */ });
it('reports an indicator without scales and skips it', function () {});
it('writes no form for a type without components', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Urutan field: komponen id lalu indikator id; opsi: `nilai_skala` numerik lalu id.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah evaluasi-proposal-v1`

---

### Task 3: Langkah `evaluasi-monev-v1`

**Files:**
- Create: `app/LegacyMigration/Evaluations/{MonevBlueprint,MonevEvaluation,MonevVersion,MonevQuestion,MonevForms}.php`, `app/LegacyMigration/Steps/MigrateMonevEvaluations.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateMonevEvaluationsTest.php`

**Interfaces:**
- Consumes: `EvaluationFormWriter` (Task 2), `TypeUsage::read()` + `V1Blueprint::cycleOf()` (Task 1), `FormV1Structure::forType()->monev[$cycle]['step']`, `MonevPercent::of()`.
- Produces:
  - `MonevBlueprint::read(MigrationContext $context, ColumnText $text): list<MonevEvaluation>`; `MonevEvaluation(int $typeId, int $monevId, string $title, int $cycle, bool $active, list<MonevVersion> $versions)`; `MonevVersion(int $questionnaireId, int $number, CarbonImmutable $at, list<MonevQuestion> $questions)`; `MonevQuestion(int $questionId, EvaluationField $field, list<int> $choiceIds)`.
  - Tipe: Text → `textarea`, Radio → `radio`, Checkbox → `checkbox`; Radio/Checkbox tanpa pilihan → `textarea` + `DerivedValue`; tipe lain → `InvalidValue`, dilewati. `required` = `is_required` v1. Opsi pilihan: label = `trim(keterangan)` dipotong, kembar → akhiran `" (v1 #<id>)"`, `value` kosong. Field terakhir tiap versi: Hasil Monev (keputusan builder 5).
  - Kuesioner yang monevnya tidak punya siklus di jenisnya → `InvalidValue` "monev tanpa siklus di jenis ini", dilewati.
  - Tautan langkah (keputusan builder 4): `attach(step, form, order = urutan id monev, required, active = monevs.is_active)`.
  - `MonevForms::load(MigrationContext $context): self`: `form(int $typeId, int $monevId): ?int`; `version(int $questionnaireId): ?array{version: int, number: int, hasil: int}`; `latest(int $typeId, int $monevId): ?array{version: int, number: int, hasil: int}` (`hasil` = id field Hasil Monev versi itu). Dipakai Task 8.
  - IdMap: `('questionnaire_forms', id, 'review_evaluation_form_versions')`, `('questionnaire_forms', id, 'review_form_fields')` (field Hasil Monev), `('questions', id, 'review_form_fields')`, `('choices', id, 'review_form_field_options')`.
  - Arsip `questionnaire_forms`, `questions`, `question_types`, `choices`. `RowCount` kuesioner → versi, pertanyaan → field, pilihan → opsi.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('builds one evaluation form per v1 monev and type with a version per questionnaire', function () {
    // kuesioner #18 (version 1), #19 (version 2, parent 18) jenis 1 monev 10 "Monev 70 Penelitian 2025"
    // → Form "Evaluasi Monev 70 Penelitian 2025 Penelitian (v1)", versi 1 dan 2
});
it('ends every version with the information-only monev result field', function () {});
it('maps v1 question types to field types', function () {});
it('attaches every monev form to its cycle step and requires only the newest active one', function () {
    // Pengabdian 70: monev #9 dan #16 aktif, #6 nonaktif → tiga baris step_evaluation_forms; hanya #16 wajib; #6 tidak aktif
});
it('gives a reviewer assigned to a v1 monev cycle exactly one required sheet', function () {
    // sesudah langkah: induk Approved Form v1, AssignCycleReviewer::run(induk, langkah Monev I, reviewer, operator)
    // → kursi baru punya tepat satu reviewer_form_assignments is_required, ke Form monev #16
});
it('reports a questionnaire whose monev has no cycle in its type', function () {});
it('resolves versions back for later steps', function () { /* MonevForms::version(19)['number'] === 2, latest(1, 10) */ });
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Waktu Form = `created_at` kuesioner pertama; versi = `created_at` kuesionernya; urutan pertanyaan = id.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah evaluasi-monev-v1`

---

### Task 4: Langkah `review` (kursi, lembar penilaian, pakuan)

**Files:**
- Create: `app/LegacyMigration/Reviews/{Seat,ReviewSeats,ResponseGroups,CohortPins,ProposalScores}.php`, `app/LegacyMigration/Steps/MigrateReviews.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateReviewsTest.php`, `tests/Unit/LegacyMigration/ResponseGroupsTest.php`

**Interfaces:**
- Consumes: `MigratedSubmissions` (MIG-3), IdMap `reviewers` (MIG-2, semua id v1 per tahun → satu reviewer v2), IdMap dari Task 2.
- Produces:
  - `final readonly class Seat { public function __construct(public int $winnerId, public array $loserIds /* list<int> */, public int $submissionId, public int $reviewerId) {} }`; `ReviewSeats::group(list<LegacyRow> $rows, array $lastEvaluationAt /* array<int rsrId, CarbonImmutable> */, MigrationContext $context): list<Seat>` (keputusan builder 6).
  - `ResponseGroups::split(array $byVersion): list<array{version: int, created: CarbonImmutable, submitted: CarbonImmutable, superseded: ?CarbonImmutable}>` — masukan `array<int versionId, array{number: int, first: CarbonImmutable, last: CarbonImmutable}>`, keluaran urut `number`, `superseded` = `created` kelompok sesudahnya. Dipakai Task 8.
  - `CohortPins`: `add(int $periodId, int $stepId, int $formId, int $versionId, int $versionNumber, CarbonImmutable $at): void`; `write(): int` — satu `evaluation_form_pins` per (periode, langkah, Form), versi bernomor terbesar, `pinned_at` = `$at` terkecil. Dipakai Task 8.
  - `ProposalScores::of(list<LegacyRow> $evaluations, MigrationContext $context): array<int versionId, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int fieldId, string>}>` untuk baris `submission_evaluations` satu kursi (versi lewat IdMap komponen); nilai = `value ?? label` opsi skala; indikator berulang: id terbesar menang, sisanya `DuplicateRow`; skala tak terpetakan → `OrphanReference`. Pemanggil meneruskan `number`/`first`/`last` ke `ResponseGroups::split()`.
  - Baris: `submission_reviewers` (`created_at`/`updated_at` kursi pemenang); `reviewer_form_assignments` hanya untuk kursi berlembar (`is_required` true, `assigned_at` = `created_at` kursi, `due_date` kosong, `is_active` true); `review_form_responses` status `submitted` (konstanta yang dipakai `SubmitEvaluationAnswers`), `final_notes` kosong; `review_form_field_responses`.
  - IdMap `('reviewer_submission_revisions', id, 'submission_reviewers')` untuk pemenang **dan** yang kalah (catatan kursi yang kalah ikut kursi pemenang).
  - Arsip `reviewer_submission_revisions`, `submission_evaluations`. `RowCount('review', 'reviewer_submission_revisions', n, 'submission_reviewers', m)`, `RowCount('review', 'submission_evaluations', n, 'review_form_field_responses', m)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('supersedes older versions with the next one', function () { /* ResponseGroups::split dua versi → [superseded = created versi 2, null] */ });

it('writes one active seat per submission and reviewer with its scores', function () {
    // pengajuan v1 Disetujui, dua kursi; kursi A dinilai → completed + satu lembar submitted, submitted_at = skor terakhir;
    // kursi B tanpa skor → not_required
});
it('keeps a seat without scores pending while the submission awaits a decision', function () {});
it('merges seats of the same person, keeping the most recently scored one', function () {
    // dua baris reviewer v1 (tahun 2024 dan 2025) orang sama di satu pengajuan → satu kursi; ids(DuplicateRow) === [id kalah]
});
it('takes the last scale when an indicator was scored twice', function () {});
it('pins the cohort to the highest scored version at the first sheet', function () {});
it('[BR-REV-12] hides migrated scores from the researcher until the submission is decided', function () {
    // VisibleReviewerScores::run(pengusul, pengajuan under_review)['visible'] === false;
    // pengajuan approved → true dan scores memuat label indikator
});
it('reports seats of unmigrated submissions or reviewers', function () { /* OrphanReference */ });
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Baca skor berkelompok per kursi dengan join `scale_definitions` → `evaluation_indicators` → `evaluation_components` di sumber; insert per 500 baris.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah review`

---

### Task 5: Langkah `revisi` (catatan dan perbaikan)

**Files:**
- Create: `app/LegacyMigration/Reviews/{ResubmitAudit,FixTargets}.php`, `app/LegacyMigration/Steps/MigrateRevisions.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateRevisionsTest.php`

**Interfaces:**
- Consumes: IdMap `reviewer_submission_revisions` (Task 4), `user_profiles` (MIG-2), `LegacyFiles::import()` + `DocumentRule` (MIG-3), `ResubmitFormSubmission::AUDIT_DESCRIPTION` (Task 1).
- Produces:
  - `review_summaries` (keputusan builder 8): `reviewer_id` = `author_reviewer_id` = reviewer kursinya, `created_at`/`updated_at` v1. `review_summary_attachments` dari `file_path`; file hilang/ditolak → catatan tetap masuk tanpa lampiran.
  - Draf (`is_submitted = 0`) → `UnsentDraft`; baris tanpa status, teks, dan file → `EmptyRow`.
  - `FixTargets::of(MigrationContext $context): self` dengan `summaryFor(LegacyRow $fix): ?int` — catatan rujukan bila dipindah, selain itu catatan dipindah terbaru (`created_at`, id) pengajuan yang sama; tidak ada → `OrphanReference`.
  - `review_comments` (keputusan builder 9): `user_id` = user v2 profil perbaikan, `reviewer_id` kosong, `parent_comment_id` kosong; `review_comment_attachments` dari `file_path_after`.
  - `ResubmitAudit::row(int $submissionId, int $userId, int $legacyId, CarbonImmutable $at): array` — bentuk `SubmitAudit::row()`, deskripsi `ResubmitFormSubmission::AUDIT_DESCRIPTION`; satu per perbaikan.
  - IdMap `('submission_revisions', id, 'review_summaries')`, `('revision_fixes', id, 'review_comments')`.
  - Arsip `submission_revisions`, `submission_revision_statuses`, `revision_fixes`. Satu `RowCount` per pasangan.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('opens notes of submissions under revision and resolves the rest', function () {
    // pengajuan needs_revision dan resubmitted → open; approved → resolved; summary_notes = keterangan di-trim
});
it('attaches the reviewer file to the note', function () { /* path legacy/submission_revisions/... ada di disk privat */ });
it('keeps a note whose file is missing, without the attachment', function () {});
it('skips draft and empty notes and reports them', function () { /* ids(UnsentDraft), ids(EmptyRow) */ });
it('writes a placeholder for a sent note without text', function () {});
it('threads the revised proposal under the note as the proposer', function () {
    // review_comments.user_id = user pengusul; lampiran = file perbaikan; satu entri audit kirim ulang pada waktu perbaikan
});
it('threads a fix that points at an empty note under the latest migrated note', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah revisi`

---

### Task 6: Langkah `putaran`

**Files:**
- Create: `app/LegacyMigration/Reviews/{RoundPlan,RoundWriter}.php`, `app/LegacyMigration/Steps/MigrateReviewRounds.php`
- Test: `tests/Unit/LegacyMigration/RoundPlanTest.php`, `tests/Feature/LegacyMigration/Steps/MigrateReviewRoundsTest.php`

**Interfaces:**
- Consumes: baris v2 hasil Task 4–5 (kursi, lembar, catatan, balasan) untuk pengajuan induk ber-`legacy_id` yang punya kursi. Tidak membaca sumber v1.
- Produces:
  - `RoundPlan::for(string $status, bool $hasNotes): list<array{kind: ReviewRoundKind, outcome: ?string, participants: 'all'|'note_holders', finished: bool}>` (`outcome` null = berjalan; `finished` = peserta Selesai). Keputusan builder 1 dan 10:
    | status | catatan | putaran |
    | --- | --- | --- |
    | `approved`, `rejected` | tidak | 1 penilaian `ready`, semua Selesai |
    | `approved`, `rejected` | ya | 1 penilaian `needs_revision`, 2 pemeriksaan `ready` (pemegang catatan), semua Selesai |
    | `needs_revision` | ya/tidak | 1 penilaian `needs_revision`, semua Selesai |
    | `resubmitted` | ya | 1 penilaian `needs_revision` Selesai, 2 pemeriksaan berjalan (pemegang catatan terbuka, belum Selesai) |
    | `under_review`, `submitted` | ya/tidak | 1 penilaian berjalan; peserta yang lembarnya terkirim Selesai pada `submitted_at`, sisanya belum |
    | `draft` | | tanpa putaran, `InvalidValue` "pengajuan draf dengan reviewer" |
  - `outcome` memakai `ReviewRound::OUTCOME_READY` / `OUTCOME_NEEDS_REVISION`; `kind` peserta = `kind` putarannya.
  - Waktu: putaran 1 selesai = waktu terakhir di antara `submitted_at` lembar dan `created_at` catatan, atau `updated_at` pengajuan bila tidak ada; putaran 2 selesai = waktu terakhir di antara balasan perbaikan dan `updated_at` pengajuan. Peserta Selesai tanpa lembar = waktu selesai putarannya. `created_at` putaran = kursi pertama.
  - `RowCount('putaran', 'submissions', n induk berkursi, 'review_rounds', m)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('plans rounds from the final v1 state', function (string $status, bool $notes, array $plan) {
    expect(RoundPlan::for($status, $notes))->toBe($plan);
})->with([/* setiap baris tabel di atas */]);

it('closes the rounds of a decided submission', function () {});
it('[BR-REV-16] lets a migrated resubmitted submission be rechecked and then decided', function () {
    // pengajuan resubmitted, satu kursi pemegang catatan open: ResolveReviewSummary lalu FinishReviewRound oleh reviewernya
    // → DecisionReadiness::run($s)->ready === true
});
it('[BR-REV-16] lets the last reviewer of a migrated submission under review finish the round', function () {
    // under_review, kursi A completed (Selesai), kursi B pending: B membuka lembar (StartEvaluationForm), mengirimnya (SubmitEvaluationAnswers),
    // FinishReviewRound → putaran ready, DecisionReadiness ready
});
it('writes no round for monev reports', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah putaran`

---

### Task 7: Langkah `laporan-monev`

**Files:**
- Create: `app/LegacyMigration/Monev/{ReportCycle,ReportCycles,ReportAnswers,MonevReportAudit}.php`, `app/LegacyMigration/Steps/MigrateMonevReports.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateMonevReportsTest.php`

**Interfaces:**
- Consumes: `MigratedSubmissions`, `FormV1Structure::forType()->monev` (termasuk `labels`, Task 1), `TypeUsage` + `V1Blueprint` (siklus per jenis file dan per persen monev), `LegacyFiles::import()` + `DocumentRule`.
- Produces:
  - `ReportCycles::read(MigrationContext $context, MigratedSubmissions $submissions): list<ReportCycle>`; `ReportCycle(int $v1SubmissionId, int $cycle, list<LegacyRow> $monevRows, list<LegacyRow> $files)`. Siklus file = siklus jenis filenya di blueprint jenis pengajuan; siklus baris monev = `cycleOf(MonevPercent::of(nama monev))`. Tanpa siklus → `OrphanReference`.
  - Induk bukan `approved` → setiap baris `InvalidValue` "monev pada pengajuan yang belum disetujui (BR-MON-01)", dilewati.
  - `ReportAnswers::of(ReportCycle $cycle, FormV1 $form, MigrationContext $context): array<int fieldId, string>` — field file = path dari `import()`; field URL = `trim(file_url)` bila berawalan `http://` atau `https://`, selain itu `InvalidValue`; baris tanpa path dan URL → `InvalidValue` "file_path dan file_url kosong"; ganda per field → terbaru (`created_at`, id) menang, sisanya `DuplicateRow` dan tidak disalin.
  - Baris laporan anak (keputusan builder 11): `form_id` dan `form_phase_detail_id` siklus itu, `parent_submission_id`, `submitted_by` dan `submission_period_id` induk, `status` `Submitted::$name` atau `Draft::$name`, `is_submitted`, `last_completed_step` 1, `cycle_opened_at`, `submitted_field_labels` (terkirim saja), `created_at` = kejadian pertama, `updated_at` = terakhir.
  - `MonevReportAudit::row(int $reportId, int $userId, int $legacyId, CarbonImmutable $at): array` — bentuk `SubmitAudit::row()`, deskripsi `MonevCycles::REPORT_SUBMITTED_AUDIT`; satu per laporan terkirim (B30 d).
  - IdMap `('submission_monevs', id, 'form_submissions')` (laporan anak, dipakai Task 8), `('submission_additional_files', id, 'form_field_responses')`.
  - Arsip `submission_additional_files`. `RowCount('laporan-monev', 'submission_additional_files', n, 'form_field_responses', m)`, `RowCount('laporan-monev', 'submissions', n induk bersiklus, 'form_submissions', laporan)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('writes a sent report per cycle with its files', function () {
    // induk approved jenis 1, file "Laporan Kemajuan 70%" dan "Logbook 100%" → laporan siklus 1 dan 2, keduanya submitted,
    // path legacy/..., satu entri REPORT_SUBMITTED_AUDIT per laporan pada waktu file terakhir
});
it('reads the report date the cycle board shows', function () {
    // tanggal kirim siklus 1 yang dikembalikan MonevCycles::run($induk) (dari FirstSubmitAt) = waktu file terakhir (B30 d)
});
it('writes a draft report for a cycle with a reviewer but no files', function () {});
it('keeps the newest file per field and reports the rest', function () {});
it('stores URL file types as links', function () {});
it('refuses monev on a submission that was not approved', function () {});
it('reports a file whose type has no field in its cycle', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Baris baca per pengajuan induk berkelompok; insert per 500 baris; penyalinan file di dalam transaksi langkah (seperti `pengajuan`).
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah laporan-monev`

---

### Task 8: Langkah `penilaian-monev`

**Files:**
- Create: `app/LegacyMigration/Monev/{MonevSeats,MonevAnswers}.php`, `app/LegacyMigration/Steps/MigrateMonevScores.php`
- Test: `tests/Feature/LegacyMigration/Steps/MigrateMonevScoresTest.php`

**Interfaces:**
- Consumes: IdMap `('submission_monevs', id, 'form_submissions')` (Task 7), `reviewers` (MIG-2), `questions`/`choices`/`questionnaire_forms` (Task 3), `MonevForms` (Task 3), `ResponseGroups` + `CohortPins` (Task 4).
- Produces:
  - Kursi per baris `submission_monevs` pada laporan anaknya; (laporan, reviewer v2) ganda → digabung, `DuplicateRow`. `monev_id` yatim → `OrphanReference` (B30 b). `evaluation_status`: `completed` bila lembar ditulis, `pending` untuk Belum Dimonev; status lain tanpa jawaban dan tanpa hasil → `pending` + `InvalidValue` "status monev sudah dinilai tanpa jawaban".
  - Penugasan ke `MonevForms::form(jenis, monev)`; tidak ada Form → kursi tanpa penugasan + `InvalidValue` "kuesioner monev tidak ada untuk jenis ini".
  - `MonevAnswers::group(list<LegacyRow> $answers, LegacyRow $monevRow, MonevForms $forms, MigrationContext $context): array<int versionId, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int fieldId, string>}>` (bentuk sama dengan `ProposalScores::of()`; `first`/`last` dari `created_at`/`updated_at` jawaban): per kuesioner; jawaban di kuesioner lain dari (jenis, monev) barisnya → `InvalidValue`, dilewati. Text/Radio bertumpuk → id terbesar menang, `DuplicateRow`. Radio: nilai = label opsi pilihan yang teksnya sama (lewat IdMap `choices`), tidak cocok → teks apa adanya + `InvalidValue`. Checkbox: gabungan semua baris dipecah `;`, di-trim, unik, urut pilihan, teks tak dikenal di akhir; disimpan `json_encode(list<string>, JSON_UNESCAPED_UNICODE)`.
  - Hasil Monev (Lolos/Tidak Lolos): jawaban di field `hasil` versi lembar terkini; tanpa jawaban kuesioner → satu lembar di `MonevForms::latest()` berisi hasil saja, `submitted_at` = `updated_at` baris monev.
  - Pakuan lewat `CohortPins` (periode induk, langkah siklus, Form).
  - Arsip `submission_monevs`, `submission_monev_statuses`, `answers`. `RowCount('penilaian-monev', 'submission_monevs', n, 'submission_reviewers', m)`, `RowCount('penilaian-monev', 'answers', n, 'review_form_field_responses', m)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
it('scores a monev report with the v1 answers and the result', function () {
    // Lolos dengan jawaban Text, Radio, Checkbox → kursi completed, satu lembar submitted, Hasil Monev "Lolos"
});
it('[BR-MON-09] shows the migrated monev score to the researcher', function () {
    // VisibleReviewerScores::run(pengusul, laporan)['visible'] === true
});
it('shows a checkbox choice containing a comma as one choice', function () {
    // pilihan "Laporan kemajuan, final" dan "Log book"; jawaban "Laporan kemajuan, final;Log book"
    // → FieldResponseFormatter menampilkan "Laporan kemajuan, final, Log book" dari dua nilai JSON
});
it('keeps answers on an older questionnaire as superseded history', function () {});
it('writes a result-only sheet when v1 has a result but no answers', function () {});
it('leaves a seat pending for a report not yet scored', function () {});
it('[BR-MON-02] opens Monev II after a scored Monev I in an active period', function () {
    // induk approved di periode aktif (tanggal dari period_dates), laporan I terkirim + kursi completed Lolos,
    // tanpa laporan II → MonevCycles::run($induk)[1]->state === MonevCycleState::Open
});
it('reports answers filed under another type\'s questionnaire', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi.** Jawaban dibaca berkelompok per baris monev; insert per 500 baris.
- [ ] **Step 4: Jalankan** — PASS.
- [ ] **Step 5: Commit** — `feat(legacy): langkah penilaian-monev`

---

### Task 9: Tindak lanjut operator, rangkaian ujung ke ujung, dokumentasi, latihan

**Files:**
- Create: `app/LegacyMigration/Steps/MigrateOperatorFollowUps.php`
- Modify: `app/LegacyMigration/StepRegistry.php`, `tests/Feature/LegacyMigration/StepRegistryTest.php`, `docker/legacy-migration/README.md`, `docs/plans/2026-11-23-migrasi-v1-roadmap.md`, `docs/plans/2026-11-11-fase-reuse-catatan-bug.md` (B30, B31 → Selesai), `docs/plans/keputusan-pemilik.md` (P11)
- Test: `tests/Feature/LegacyMigration/Steps/MigrateOperatorFollowUpsTest.php`, `tests/Feature/LegacyMigration/ReviewMonevMigrationTest.php`

**Interfaces:**
- Produces:
  - Langkah `tindak-lanjut` hanya membaca v2. Satu `Finding(OperatorFollowUp)` per pengajuan induk ber-`legacy_id` dengan status `submitted`, `under_review`, `needs_revision`, atau `resubmitted` (tabel `submissions`, id = `legacy_id`), detail `"{status}, periode {aktif|tertutup}, {keadaan putaran}"`, mis. `"under_review, periode aktif, putaran 1 penilaian berjalan (1 dari 2 selesai)"`, `"submitted, periode tertutup, belum ada penilai"`. Periode aktif = tanggal `submission_dates` terakhir periode itu masih di depan. Satu `Finding(OperatorFollowUp)` per kursi (proposal dan monev) yang reviewernya pengusul atau anggota `active` pengajuan induk: `"reviewer juga anggota pengajuan (BR-REV-02)"`.
  - Urutan: `organisasi, komponen-rab, skema, pengguna, profil, reviewer, form-v1, periode, pengajuan, anggota, mahasiswa, mitra, rab, target-luaran, evaluasi-proposal-v1, evaluasi-monev-v1, review, revisi, putaran, laporan-monev, penilaian-monev, tindak-lanjut`.

- [ ] **Step 1: Tulis test yang gagal**

```php
// MigrateOperatorFollowUpsTest
it('lists hanging and running reviews for the operator', function () { /* 2 butir: periode tertutup dan aktif */ });
it('lists reviewers who are members of the submission they reviewed', function () {});

// ReviewMonevMigrationTest: fixture kecil semua tabel MIG-2..4, legacy:migrate lewat perintah,
// storage sementara berisi satu file catatan reviewer dan satu file laporan monev
it('shows a reviewer their migrated evaluation sheet', function () {
    // ReviewerEvaluation untuk reviewer itu memuat versi, label, dan jawaban v1-nya
});
it('lets the proposer read the reviewer note and download its attachment', function () {});
it('runs monev in an active period after migration', function () { /* Monev I selesai, Monev II terbuka */ });
it('archives every source table at most once', function () {});
it('counts rows for every MIG-4 step in the report', function () {});
```

- [ ] **Step 2: Jalankan, pastikan gagal** (langkah belum terdaftar).
- [ ] **Step 3: Implementasi** `MigrateOperatorFollowUps`, daftarkan semua langkah di `StepRegistry`, perbarui `StepRegistryTest`.
- [ ] **Step 4: Gate penuh**, satu per satu dengan watchdog: `composer run quality` di container (`env COMPOSER_PROCESS_TIMEOUT=0`), `npm run quality`. Baca hasilnya; kegagalan dilaporkan apa adanya.
- [ ] **Step 5: Latihan dengan dump asli** (runner migrasi, database kosong `simpas_migrasi`, salinan storage kosong atau milik pemilik): isi sementara `schemes.php`, `rules.php`, `period_dates.php` **tanpa di-commit**, jalankan `legacy:migrate`, catat durasi, hitungan per langkah, dan jumlah temuan per kode. Cocokkan dengan "Fakta dari dump" (kursi 4.833 − 41 ganda, catatan 2.958, draf 69, kosong 1.145, perbaikan 722, baris monev 2.904, tindak lanjut 9 + 69 + konflik). Kembalikan berkas sementara (`git checkout -- database/legacy`).
- [ ] **Step 6: Dokumentasi.** README: bagian MIG-4 (langkah, keputusan builder 1–13). Roadmap: MIG-4 **selesai** + tanggal latihan. Catatan terpusat: B30 dan B31 ke Selesai (commit Task 1, 7, 8). `keputusan-pemilik.md`: P11 (keputusan builder MIG-4, butir 1 disebut paling atas, sebelum hari pindah).
- [ ] **Step 7: Commit** — `feat(legacy): rangkaian MIG-4 dan latihan`
