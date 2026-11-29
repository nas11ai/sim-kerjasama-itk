<?php

use App\LegacyMigration\SchemeLimits;
use App\Models\FormSubmission;
use App\Models\User;
use App\Queries\Submission\ReadableSubmissionAnswers;
use App\Queries\Submission\SubmissionYear;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fixture kecil semua tabel v1 yang dibaca langkah MIG-2 dan MIG-3 (tabel MIG-4 kosong); periode sudah lewat, jadi tanggalnya diturunkan.
 * Pengusul = profil 50 (user 1); anggota aktif = profil 53 (user 4); anggota yang belum disetujui = profil 54 (user 5).
 */
beforeEach(function () {
    Storage::fake('local');
    config(['legacy.storage_path' => legacyStorage()]);
    $this->seed(ReferenceDataSeeder::class);
    app()->bind(SchemeLimits::class, fn () => SchemeLimits::of([
        51 => ['max_budget' => 50_000_000, 'max_members' => 4, 'duration_months' => 12],
    ]));

    legacyFixture(
        'faculties', 'study_programs', 'budget_plan_components', 'submission_types', 'scheme_types', 'schemes',
        'scheme_level_of_technology_readinesses', 'level_of_technology_readinesses', 'submissions', 'submission_members',
        'submission_member_statuses', 'users', 'user_profiles', 'user_statuses', 'roles', 'reviewers', 'reviewer_statuses',
        'reviewer_roles', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files',
        'submission_periods', 'submission_categories', 'submission_category_statuses', 'scheme_submission_categories',
        'submission_statuses', 'research_focuses', 'reviewer_submission_revisions', 'submission_evaluations',
        'submission_student_members', 'submission_partners', 'submission_budget_plans', 'budget_plan_outers',
        'budget_plan_outer_types', 'submission_outers', 'submission_outer_types',
        // MIG-4: kosong di sini; ReviewMonevMigrationTest mengisinya.
        'evaluation_components', 'evaluation_component_statuses', 'evaluation_indicators', 'evaluation_indicator_statuses', 'scale_definitions',
        'scale_definition_statuses', 'questionnaire_forms', 'questions', 'question_types', 'choices', 'answers', 'submission_monev_statuses',
        'submission_revisions', 'submission_revision_statuses', 'revision_fixes',
        // MIG-5: kosong di sini; OutputAnnouncementMigrationTest mengisinya.
        'publication_histories', 'articles', 'meeting_histories', 'books', 'pks', 'journal_types', 'meeting_types',
        'intellectual_properties', 'intellectual_property_files', 'intellectual_property_types', 'prototypes', 'prototype_files', 'prototype_types',
        'posts', 'post_files', 'post_statuses', 'post_file_statuses', 'user_activity_logs',
    );
    legacyInsert('faculties', [['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis']]);
    legacyInsert('study_programs', [['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika']]);
    legacyInsert('budget_plan_components', [['id' => 1, 'nama' => 'Perjalanan', 'is_active' => 1, 'created_at' => '2024-01-02 03:04:05', 'updated_at' => '2024-01-02 03:04:05']]);
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian', 'created_at' => '2018-01-01 00:00:00', 'updated_at' => '2018-01-01 00:00:00']]);
    legacyInsert('scheme_types', [['id' => 3, 'nama' => 'Penelitian', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
    legacyInsert('schemes', [['id' => 51, 'scheme_type_id' => 3, 'submission_type_id' => 1, 'nama' => 'Penelitian Mandiri', 'is_active' => 1, 'created_at' => '2024-02-03 04:05:06', 'updated_at' => '2024-03-04 05:06:07']]);
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('roles', [['id' => 6, 'nama' => 'Dosen']]);
    legacyInsert('reviewer_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('submission_statuses', [['id' => 2, 'nama' => 'Disetujui'], ['id' => 3, 'nama' => 'Sedang Direvisi']]);
    legacyInsert('submission_member_statuses', [['id' => 2, 'nama' => 'Disetujui'], ['id' => 3, 'nama' => 'Menunggu Persetujuan']]);
    legacyInsert('research_focuses', [['id' => 3, 'nama' => 'Smart City']]);
    legacyInsert('submission_category_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('submission_categories', [['id' => 1, 'submission_category_status_id' => 1, 'nama' => 'Kategori A']]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 51, 'submission_category_id' => 1]]);
    legacyInsert('submission_periods', [[
        'id' => 16, 'submission_category_id' => 1, 'period' => 'Lama', 'open_time' => '2018-12-01 08:00:00',
        'close_time' => '2019-03-01 00:00:00', 'last_progress_time' => '2019-06-30 17:00:00', 'created_at' => '2018-12-01 00:00:00', 'updated_at' => '2018-12-01 00:00:00',
    ]]);
    legacyInsert('budget_plan_outer_types', []);
    legacyInsert('submission_outer_types', [['id' => 1, 'nama' => 'Publikasi Ilmiah']]);

    $password = password_hash('lama-rahasia', PASSWORD_BCRYPT);
    putLegacy('private/proposal/10/p.pdf', '%PDF-1.4 fixture');
    $stamp = ['email_verified_at' => '2025-01-19 13:07:17', 'created_at' => '2018-12-01 13:07:17'];
    legacyInsert('users', [
        ['id' => 1, 'email' => 'dosen@itk.test', 'password' => $password, 'user_status_id' => 1, 'role_id' => 6] + $stamp,
        ['id' => 4, 'email' => 'anggota@itk.test', 'password' => $password, 'user_status_id' => 1, 'role_id' => 6] + $stamp,
        ['id' => 5, 'email' => 'menunggu@itk.test', 'password' => $password, 'user_status_id' => 1, 'role_id' => 6] + $stamp,
    ]);
    legacyInsert('user_profiles', [
        ['id' => 50, 'user_id' => 1, 'study_program_id' => 11, 'nama' => 'Dosen Uji', 'created_at' => '2018-12-01 13:07:17'],
        ['id' => 53, 'user_id' => 4, 'study_program_id' => 11, 'nama' => 'Anggota Aktif', 'created_at' => '2018-12-01 13:07:17'],
        ['id' => 54, 'user_id' => 5, 'study_program_id' => 11, 'nama' => 'Anggota Menunggu', 'created_at' => '2018-12-01 13:07:17'],
    ]);
    legacyInsert('submissions', [
        [
            'id' => 10, 'submission_period_id' => 16, 'scheme_id' => 51, 'submission_status_id' => 3, 'research_focus_id' => 3, 'submission_type_id' => 1,
            'user_profile_id' => 50, 'judul_penelitian' => 'Judul Revisi', 'abstrak' => 'Abstrak revisi', 'nomor_telepon' => '0812', 'total_dana' => '3000',
            'proposal_file_path' => 'private/proposal/10/p.pdf', 'is_submitted' => 1, 'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00',
        ],
        [
            'id' => 11, 'submission_period_id' => 16, 'scheme_id' => 51, 'submission_status_id' => 2, 'submission_type_id' => 1,
            'user_profile_id' => 50, 'judul_penelitian' => 'Judul Tertua', 'abstrak' => 'Abstrak tertua', 'kata_kunci' => 'kunci lama',
            'is_submitted' => 1, 'created_at' => '2018-12-27 03:00:00', 'updated_at' => '2019-01-01 03:00:00',
        ],
    ]);
    legacyInsert('submission_members', [
        ['id' => 1, 'submission_id' => 10, 'user_profile_id' => 53, 'submission_member_status_id' => 2, 'created_at' => '2024-02-01 03:00:00'],
        ['id' => 2, 'submission_id' => 10, 'user_profile_id' => 54, 'submission_member_status_id' => 3, 'created_at' => '2024-02-01 03:00:00'],
    ]);
    legacyInsert('submission_student_members', [['id' => 1, 'submission_id' => 10, 'study_program_id' => 11, 'nama_mahasiswa' => 'Mahasiswa Uji', 'nim' => '11111', 'created_at' => '2024-02-01 03:00:00']]);
    legacyInsert('submission_partners', [['id' => 1, 'submission_id' => 10, 'nama_mitra' => 'Mitra Uji', 'cp_mitra' => 'CP', 'created_at' => '2024-02-01 03:00:00']]);
    legacyInsert('submission_budget_plans', [['id' => 1, 'submission_id' => 10, 'budget_plan_component_id' => 1, 'item' => 'Tiket', 'satuan' => 'buah', 'volume' => '2', 'harga_satuan' => '1500', 'total' => '3000', 'created_at' => '2024-02-01 03:00:00']]);
    legacyInsert('submission_outers', [['id' => 1, 'submission_id' => 10, 'submission_outer_type_id' => 1, 'created_at' => '2024-02-01 03:00:00']]);
});

it('shows a migrated submission that needs revision to its proposer with all answers and the proposal', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $proposer = User::where('email', 'dosen@itk.test')->sole();
    $submission = FormSubmission::query()->where('legacy_id', 10)->sole();
    $answers = collect(ReadableSubmissionAnswers::run($submission))->keyBy('label');
    $proposal = $answers['Berkas Proposal'];

    expect($submission->status?->key())->toBe('needs_revision')
        ->and($answers['Judul']->value)->toBe('Judul Revisi')
        ->and($answers['Abstrak']->value)->toBe('Abstrak revisi')
        ->and($answers['Fokus Riset']->value)->toBe('Smart City')
        ->and($answers['Nomor Telepon']->value)->toBe('0812')
        ->and($proposal->isFile)->toBeTrue()
        ->and($proposal->downloadUrl)->not->toBeNull();

    $this->actingAs($proposer)->get(route('user.submissions.show', $submission))->assertOk();
    $this->actingAs($proposer)->get((string) $proposal->downloadUrl)->assertOk()->assertDownload();
});

it('lets an active member read the submission and keeps an invited member out', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $submission = FormSubmission::query()->where('legacy_id', 10)->sole();

    // BR-SM-07 — hanya anggota aktif (Disetujui v1) yang lolos akses level pengajuan.
    expect($submission->isAccessibleBy(User::where('email', 'anggota@itk.test')->sole()))->toBeTrue()
        ->and($submission->isAccessibleBy(User::where('email', 'menunggu@itk.test')->sole()))->toBeFalse();
    $this->actingAs(User::where('email', 'menunggu@itk.test')->sole())->get(route('user.submissions.show', $submission))->assertForbidden();
});

it('[BR-FE-11] reads every answer of the oldest v1 submission', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $oldest = FormSubmission::query()->where('legacy_id', 11)->sole();
    $answers = collect(ReadableSubmissionAnswers::run($oldest))->keyBy('label');

    expect($oldest->created_at?->year)->toBe(2018)
        ->and($answers['Judul']->value)->toBe('Judul Tertua')
        ->and($answers['Abstrak']->value)->toBe('Abstrak tertua')
        ->and($answers['Kata Kunci']->value)->toBe('kunci lama');
});

it('archives every source table at most once', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $duplicates = DB::table('legacy_records')->select('source_table', 'source_id')->groupBy('source_table', 'source_id')->havingRaw('count(*) > 1')->count();
    expect($duplicates)->toBe(0)
        ->and(DB::table('legacy_records')->where('source_table', 'submissions')->count())->toBe(2);
});

it('counts source and target rows for every MIG-3 step in the report', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $json = collect(Storage::disk('local')->files('legacy-migration'))->first(fn (string $path): bool => str_ends_with($path, '.json'));
    $counts = json_decode((string) Storage::disk('local')->get((string) $json), true)['counts'];

    $mig3 = ['form-v1', 'periode', 'pengajuan', 'anggota', 'mahasiswa', 'mitra', 'rab', 'target-luaran'];
    $rows = array_values(array_map(
        static fn (array $count): string => "{$count['step']} {$count['source_table']} {$count['source_rows']} > {$count['target_table']} {$count['target_rows']}",
        array_filter($counts, static fn (array $count): bool => in_array($count['step'], $mig3, true)),
    ));

    expect($rows)->toBe([
        'form-v1 submission_types 1 > form_phases 1',
        'periode submission_periods 1 > submission_periods 1',
        'pengajuan submissions 2 > form_submissions 2',
        'pengajuan submissions 2 > activity_log 2',
        'anggota submission_members 2 > research_members 2',
        'anggota submission_members 0 > form_submissions.submitted_by 0',
        'mahasiswa submission_student_members 1 > student_members 1',
        'mitra submission_partners 1 > submission_partners 1',
        'rab submission_budget_plans 1 > budget_line_items 1',
        'target-luaran submission_outers 1 > submission_target_outputs 1',
    ]);
});

it('[W149] counts each migrated submission in its v1 submit year', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $year = static fn (int $year): array => SubmissionYear::apply(FormSubmission::query(), $year)->pluck('legacy_id')->all();
    expect($year(2018))->toBe([11])
        ->and($year(2024))->toBe([10])
        ->and(SubmissionYear::years())->toBe([2024, 2018]);
});
