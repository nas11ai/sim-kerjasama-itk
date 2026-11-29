<?php

use App\Enums\MonevCycleState;
use App\LegacyMigration\PeriodDates;
use App\LegacyMigration\SchemeLimits;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\ReviewSummary;
use App\Models\SubmissionReviewer;
use App\Models\User;
use App\Queries\Monev\MonevCycles;
use App\Queries\Review\ReviewerEvaluation;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fixture kecil semua tabel v1 yang dibaca langkah MIG-2..MIG-4, dijalankan lewat perintah. Pengusul = profil 50 (user 1),
 * reviewer = profil 52 (user 2). Pengajuan #10 Sedang Direvisi di periode lama, #12 Disetujui di periode aktif #17.
 */
beforeEach(function () {
    Storage::fake('local');
    config(['legacy.storage_path' => legacyStorage()]);
    $this->seed(ReferenceDataSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-11-28 02:00:00', 'UTC'));
    app()->bind(SchemeLimits::class, fn () => SchemeLimits::of([51 => ['max_budget' => 50_000_000, 'max_members' => 4, 'duration_months' => 12]]));
    app()->bind(PeriodDates::class, fn () => PeriodDates::of([17 => [
        'evaluation' => '2027-01-10 23:59', 'revision' => '2027-01-20 12:00', 'output' => '2027-06-30 00:00',
        'monev' => [1 => ['submit' => '2027-02-01 08:00', 'evaluation' => '2027-02-15 08:00'], 2 => ['submit' => '2027-04-01 08:00', 'evaluation' => '2027-04-15 08:00']],
    ]]));

    legacyFixture(
        'faculties', 'study_programs', 'budget_plan_components', 'submission_types', 'scheme_types', 'schemes',
        'scheme_level_of_technology_readinesses', 'level_of_technology_readinesses', 'submissions', 'submission_members',
        'submission_member_statuses', 'users', 'user_profiles', 'user_statuses', 'roles', 'reviewers', 'reviewer_statuses',
        'reviewer_roles', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files',
        'submission_periods', 'submission_categories', 'submission_category_statuses', 'scheme_submission_categories',
        'submission_statuses', 'research_focuses', 'reviewer_submission_revisions', 'submission_evaluations',
        'submission_student_members', 'submission_partners', 'submission_budget_plans', 'budget_plan_outers',
        'budget_plan_outer_types', 'submission_outers', 'submission_outer_types',
        'evaluation_components', 'evaluation_component_statuses', 'evaluation_indicators', 'evaluation_indicator_statuses', 'scale_definitions',
        'scale_definition_statuses', 'questionnaire_forms', 'questions', 'question_types', 'choices', 'answers', 'submission_monev_statuses',
        'submission_revisions', 'submission_revision_statuses', 'revision_fixes',
        // MIG-5: kosong di sini; OutputAnnouncementMigrationTest mengisinya.
        'publication_histories', 'articles', 'meeting_histories', 'books', 'pks', 'journal_types', 'meeting_types',
        'intellectual_properties', 'intellectual_property_files', 'intellectual_property_types', 'prototypes', 'prototype_files', 'prototype_types',
        'posts', 'post_files', 'post_statuses', 'post_file_statuses', 'user_activity_logs',
    );
    reviewMonevIdentity();
    reviewMonevSubmissions();
    reviewMonevReviews();
    reviewMonevMonev();
});

function reviewMonevIdentity(): void
{
    legacyInsert('faculties', [['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis']]);
    legacyInsert('study_programs', [['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika']]);
    legacyInsert('budget_plan_components', [['id' => 1, 'nama' => 'Perjalanan', 'is_active' => 1, 'created_at' => '2024-01-02 03:04:05', 'updated_at' => '2024-01-02 03:04:05']]);
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian', 'created_at' => '2018-01-01 00:00:00', 'updated_at' => '2018-01-01 00:00:00']]);
    legacyInsert('scheme_types', [['id' => 3, 'nama' => 'Penelitian', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
    legacyInsert('schemes', [['id' => 51, 'scheme_type_id' => 3, 'submission_type_id' => 1, 'nama' => 'Penelitian Mandiri', 'is_active' => 1, 'created_at' => '2024-02-03 04:05:06', 'updated_at' => '2024-03-04 05:06:07']]);
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('roles', [['id' => 6, 'nama' => 'Dosen']]);
    legacyInsert('reviewer_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    $password = password_hash('lama-rahasia', PASSWORD_BCRYPT);
    $stamp = ['email_verified_at' => '2025-01-19 13:07:17', 'created_at' => '2018-12-01 13:07:17'];
    legacyInsert('users', [
        ['id' => 1, 'email' => 'dosen@itk.test', 'password' => $password, 'user_status_id' => 1, 'role_id' => 6] + $stamp,
        ['id' => 2, 'email' => 'reviewer@itk.test', 'password' => $password, 'user_status_id' => 1, 'role_id' => 6] + $stamp,
    ]);
    legacyInsert('user_profiles', [
        ['id' => 50, 'user_id' => 1, 'study_program_id' => 11, 'nama' => 'Dosen Uji', 'created_at' => '2018-12-01 13:07:17'],
        ['id' => 52, 'user_id' => 2, 'study_program_id' => 11, 'nama' => 'Reviewer Uji', 'created_at' => '2018-12-01 13:07:17'],
    ]);
    legacyInsert('reviewers', [['id' => 1, 'user_profile_id' => 52, 'reviewer_status_id' => 1, 'tahun' => '2026', 'created_at' => '2024-01-05 04:00:00', 'updated_at' => '2026-01-06 04:00:00']]);
}

function reviewMonevSubmissions(): void
{
    legacyInsert('submission_statuses', [['id' => 2, 'nama' => 'Disetujui'], ['id' => 3, 'nama' => 'Sedang Direvisi']]);
    legacyInsert('submission_category_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('submission_categories', [['id' => 1, 'submission_category_status_id' => 1, 'nama' => 'Kategori A']]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 51, 'submission_category_id' => 1]]);
    legacyInsert('submission_periods', [
        ['id' => 16, 'submission_category_id' => 1, 'period' => 'Lama', 'open_time' => '2023-12-01 08:00:00', 'close_time' => '2024-03-01 00:00:00',
            'last_progress_time' => '2024-06-30 17:00:00', 'created_at' => '2023-12-01 00:00:00', 'updated_at' => '2023-12-01 00:00:00'],
        ['id' => 17, 'submission_category_id' => 1, 'period' => 'Aktif', 'open_time' => '2026-01-05 08:00:00', 'close_time' => '2026-12-31 00:00:00',
            'last_progress_time' => '2027-06-30 17:00:00', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
    ]);
    legacyInsert('submission_outer_types', [['id' => 1, 'nama' => 'Publikasi Ilmiah']]);
    $base = ['scheme_id' => 51, 'submission_type_id' => 1, 'user_profile_id' => 50, 'is_submitted' => 1];
    legacyInsert('submissions', [
        ['id' => 10, 'submission_period_id' => 16, 'submission_status_id' => 3, 'judul_penelitian' => 'Judul Revisi', 'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00'] + $base,
        ['id' => 12, 'submission_period_id' => 17, 'submission_status_id' => 2, 'judul_penelitian' => 'Judul Berjalan', 'created_at' => '2026-02-01 03:00:00', 'updated_at' => '2026-04-01 03:00:00'] + $base,
    ]);
}

function reviewMonevReviews(): void
{
    foreach (['evaluation_component_statuses', 'evaluation_indicator_statuses', 'scale_definition_statuses'] as $table) {
        legacyInsert($table, [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Tidak Aktif']]);
    }
    legacyInsert('evaluation_components', [['id' => 28, 'submission_type_id' => 1, 'evaluation_component_status_id' => 1, 'nama' => 'Proposal']]);
    legacyInsert('evaluation_indicators', [['id' => 28, 'evaluation_component_id' => 28, 'evaluation_indicator_status_id' => 1, 'nama' => 'Kebaruan']]);
    legacyInsert('scale_definitions', [['id' => 100, 'evaluation_indicator_id' => 28, 'scale_definition_status_id' => 1, 'nama_skala' => 'Baik', 'nilai_skala' => '6', 'definisi' => 'Jelas']]);
    legacyInsert('reviewer_submission_revisions', [['id' => 1, 'submission_id' => 10, 'reviewer_id' => 1, 'created_at' => '2024-02-05 00:00:00']]);
    legacyInsert('submission_evaluations', [['id' => 1, 'scale_definition_id' => 100, 'reviewer_submission_revision_id' => 1, 'created_at' => '2024-02-06 00:00:00']]);
    legacyInsert('submission_revision_statuses', [['id' => 1, 'nama' => 'Revisi ke-1']]);
    putLegacy('private/submission_revisions/catatan.pdf', '%PDF-1.4 catatan');
    legacyInsert('submission_revisions', [[
        'id' => 1, 'reviewer_submission_revision_id' => 1, 'submission_revision_status_id' => 1, 'keterangan' => 'Perbaiki metode',
        'file_path' => 'private/submission_revisions/catatan.pdf', 'is_submitted' => 1, 'created_at' => '2024-02-07 00:00:00',
    ]]);
}

function reviewMonevMonev(): void
{
    legacyInsert('monevs', [['id' => 10, 'nama' => 'Monev 70 Penelitian 2026', 'is_active' => 1], ['id' => 12, 'nama' => 'Monev 100 Penelitian 2026', 'is_active' => 1]]);
    legacyInsert('file_type_formats', [['id' => 1, 'nama' => 'pdf']]);
    legacyInsert('file_types', [['id' => 1, 'file_type_format_id' => 1, 'nama' => 'Laporan Kemajuan 70%'], ['id' => 2, 'file_type_format_id' => 1, 'nama' => 'Laporan Akhir 100%']]);
    putLegacy('private/monev/12/kemajuan.pdf', '%PDF-1.4 monev');
    legacyInsert('submission_additional_files', [
        ['id' => 1, 'submission_id' => 12, 'file_type_id' => 1, 'file_path' => 'private/monev/12/kemajuan.pdf', 'created_at' => '2026-09-01 00:00:00'],
        ['id' => 2, 'submission_id' => 10, 'file_type_id' => 2, 'file_path' => 'private/monev/10/akhir.pdf', 'created_at' => '2024-05-01 00:00:00'],
    ]);
    legacyInsert('submission_monev_statuses', [['id' => 1, 'nama' => 'Lolos'], ['id' => 3, 'nama' => 'Belum Dimonev']]);
    legacyInsert('submission_monevs', [['id' => 1, 'submission_id' => 12, 'monev_id' => 10, 'reviewer_id' => 1, 'submission_monev_status_id' => 1,
        'created_at' => '2026-09-02 00:00:00', 'updated_at' => '2026-09-03 00:00:00']]);
    legacyInsert('question_types', [['id' => 1, 'nama' => 'Text']]);
    legacyInsert('questionnaire_forms', [
        ['id' => 18, 'submission_type_id' => 1, 'monev_id' => 10, 'version' => 1, 'created_at' => '2026-08-01 00:00:00'],
        ['id' => 29, 'submission_type_id' => 1, 'monev_id' => 12, 'version' => 1, 'created_at' => '2026-08-01 00:00:00'],
    ]);
    legacyInsert('questions', [
        ['id' => 1, 'questionnaire_form_id' => 18, 'question_type_id' => 1, 'pertanyaan' => 'Capaian', 'is_required' => 1],
        ['id' => 2, 'questionnaire_form_id' => 29, 'question_type_id' => 1, 'pertanyaan' => 'Akhir', 'is_required' => 1],
    ]);
    legacyInsert('answers', [['id' => 1, 'question_id' => 1, 'submission_monev_id' => 1, 'jawaban' => 'Tercapai', 'created_at' => '2026-09-03 00:00:00']]);
}

function reviewMonevSeat(int $legacySubmission): SubmissionReviewer
{
    $reviewer = Reviewer::query()->where('user_id', User::where('email', 'reviewer@itk.test')->value('id'))->sole();

    return SubmissionReviewer::query()->where('form_submission_id', FormSubmission::query()->where('legacy_id', $legacySubmission)->value('id'))
        ->where('reviewer_id', $reviewer->id)->sole();
}

it('shows a reviewer their migrated evaluation sheet', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $evaluation = ReviewerEvaluation::run(reviewMonevSeat(10), null);
    $form = $evaluation['forms'][0];
    $field = collect($form->fields)->firstWhere('label', 'Kebaruan');
    expect($form->title)->toBe('Evaluasi Proposal Penelitian (v1)')
        ->and($form->submittedAt)->not->toBeNull()
        ->and($form->versionLabel)->toBe('Versi 1')
        ->and($field?->value)->toBe('6');
});

it('lets the proposer read the reviewer note and download its attachment', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $proposer = User::where('email', 'dosen@itk.test')->sole();
    $submission = FormSubmission::query()->where('legacy_id', 10)->sole();
    $note = ReviewSummary::query()->where('form_submission_id', $submission->id)->sole();
    $path = (string) DB::table('review_summary_attachments')->where('review_summary_id', $note->id)->value('file_path');
    expect([$note->status, $note->summary_notes])->toBe(['open', 'Perbaiki metode'])
        ->and($submission->isAccessibleBy($proposer))->toBeTrue();

    $this->actingAs($proposer)->get(route('review-attachments.download', ['path' => $path]))->assertOk()->assertDownload();
});

it('runs monev in an active period after migration', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $parent = FormSubmission::query()->where('legacy_id', 12)->sole();
    $cycles = MonevCycles::run($parent);
    expect($parent->status?->key())->toBe('approved')
        ->and($cycles[0]->state)->toBe(MonevCycleState::Done)
        ->and($cycles[0]->submittedAt)->toBe('2026-09-01T08:00:00+08:00')
        ->and($cycles[1]->state)->toBe(MonevCycleState::Open);
});

it('archives every source table at most once', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $duplicates = DB::table('legacy_records')->select('source_table', 'source_id')->groupBy('source_table', 'source_id')->havingRaw('count(*) > 1')->count();
    expect($duplicates)->toBe(0)
        ->and(DB::table('legacy_records')->whereIn('source_table', ['questionnaire_forms', 'submission_monevs', 'reviewer_submission_revisions', 'submission_revisions'])->count())->toBe(5);
});

it('counts rows for every MIG-4 step in the report', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $json = collect(Storage::disk('local')->files('legacy-migration'))->first(fn (string $path): bool => str_ends_with($path, '.json'));
    $counts = json_decode((string) Storage::disk('local')->get((string) $json), true)['counts'];
    $mig4 = ['evaluasi-proposal-v1', 'evaluasi-monev-v1', 'review', 'revisi', 'putaran', 'laporan-monev', 'penilaian-monev'];
    $rows = array_values(array_map(
        static fn (array $count): string => "{$count['step']} {$count['source_table']} {$count['source_rows']} > {$count['target_table']} {$count['target_rows']}",
        array_filter($counts, static fn (array $count): bool => in_array($count['step'], $mig4, true)),
    ));

    expect($rows)->toBe([
        'evaluasi-proposal-v1 evaluation_indicators 1 > review_form_fields 1',
        'evaluasi-proposal-v1 scale_definitions 1 > review_form_field_options 1',
        'evaluasi-monev-v1 questionnaire_forms 2 > review_evaluation_form_versions 2',
        'evaluasi-monev-v1 questions 2 > review_form_fields 2',
        'evaluasi-monev-v1 choices 0 > review_form_field_options 0',
        'review reviewer_submission_revisions 1 > submission_reviewers 1',
        'review submission_evaluations 1 > review_form_field_responses 1',
        'revisi submission_revisions 1 > review_summaries 1',
        'revisi revision_fixes 0 > review_comments 0',
        'putaran submissions 1 > review_rounds 1',
        'laporan-monev submission_additional_files 2 > form_field_responses 1',
        'laporan-monev submissions 1 > form_submissions 1',
        'penilaian-monev submission_monevs 1 > submission_reviewers 1',
        'penilaian-monev answers 1 > review_form_field_responses 2',
    ]);
});
