<?php

use App\LegacyMigration\PeriodDates;
use App\LegacyMigration\SchemeLimits;
use App\Models\Announcement;
use App\Models\FormSubmission;
use App\Models\ResearchOutput;
use App\Models\User;
use App\Queries\ResearchOutput\ResearcherOutputList;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/**
 * Fixture kecil semua tabel v1 yang dibaca langkah MIG-2..MIG-5, dijalankan lewat legacy:migrate lalu legacy:verify.
 * Pengusul = profil 50 (user 1) dengan pengajuan #12 Disetujui berluaran HKI; user 1 juga menulis post #3.
 */
beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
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
        'publication_histories', 'articles', 'meeting_histories', 'books', 'pks', 'journal_types', 'meeting_types',
        'intellectual_properties', 'intellectual_property_files', 'intellectual_property_types', 'prototypes', 'prototype_files', 'prototype_types',
        'posts', 'post_files', 'post_statuses', 'post_file_statuses', 'user_activity_logs',
    );
    outputAnnouncementIdentity();
    outputAnnouncementSubmission();
    outputAnnouncementOutputs();
    outputAnnouncementPosts();
});

function outputAnnouncementIdentity(): void
{
    legacyInsert('faculties', [['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis']]);
    legacyInsert('study_programs', [['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika']]);
    legacyInsert('budget_plan_components', [['id' => 1, 'nama' => 'Perjalanan', 'is_active' => 1, 'created_at' => '2024-01-02 03:04:05', 'updated_at' => '2024-01-02 03:04:05']]);
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian', 'created_at' => '2018-01-01 00:00:00', 'updated_at' => '2018-01-01 00:00:00']]);
    legacyInsert('scheme_types', [['id' => 3, 'nama' => 'Penelitian', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
    legacyInsert('schemes', [['id' => 51, 'scheme_type_id' => 3, 'submission_type_id' => 1, 'nama' => 'Penelitian Mandiri', 'is_active' => 1, 'created_at' => '2024-02-03 04:05:06', 'updated_at' => '2024-03-04 05:06:07']]);
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('roles', [['id' => 6, 'nama' => 'Dosen']]);
    legacyInsert('users', [['id' => 1, 'email' => 'dosen@itk.test', 'password' => password_hash('lama-rahasia', PASSWORD_BCRYPT), 'user_status_id' => 1,
        'role_id' => 6, 'email_verified_at' => '2025-01-19 13:07:17', 'created_at' => '2018-12-01 13:07:17']]);
    legacyInsert('user_profiles', [['id' => 50, 'user_id' => 1, 'study_program_id' => 11, 'nama' => 'Dosen Uji', 'created_at' => '2018-12-01 13:07:17']]);
}

function outputAnnouncementSubmission(): void
{
    legacyInsert('submission_statuses', [['id' => 2, 'nama' => 'Disetujui']]);
    legacyInsert('submission_category_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('submission_categories', [['id' => 1, 'submission_category_status_id' => 1, 'nama' => 'Kategori A']]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 51, 'submission_category_id' => 1]]);
    legacyInsert('submission_periods', [['id' => 17, 'submission_category_id' => 1, 'period' => 'Aktif', 'open_time' => '2026-01-05 08:00:00',
        'close_time' => '2026-12-31 00:00:00', 'last_progress_time' => '2027-06-30 17:00:00', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']]);
    legacyInsert('submissions', [['id' => 12, 'scheme_id' => 51, 'submission_type_id' => 1, 'user_profile_id' => 50, 'is_submitted' => 1, 'submission_period_id' => 17,
        'submission_status_id' => 2, 'judul_penelitian' => 'Judul Berjalan', 'created_at' => '2026-02-01 03:00:00', 'updated_at' => '2026-04-01 03:00:00']]);
}

function outputAnnouncementOutputs(): void
{
    legacyInsert('intellectual_property_types', [['id' => 1, 'nama' => 'Hak Cipta']]);
    legacyInsert('intellectual_properties', [['id' => 1, 'intellectual_property_type_id' => 1, 'submission_id' => 12, 'judul_penelitian' => 'Aplikasi Uji',
        'tanggal' => '2026-05-01', 'created_at' => '2026-05-02 00:00:00', 'updated_at' => '2026-05-02 00:00:00']]);
    putLegacy('private/hki/sertifikat.pdf', '%PDF-1.4 hki');
    legacyInsert('intellectual_property_files', [['id' => 1, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/sertifikat.pdf', 'created_at' => '2026-05-02 00:00:00']]);
}

function outputAnnouncementPosts(): void
{
    legacyInsert('post_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('post_file_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('posts', [['id' => 3, 'user_id' => 1, 'post_status_id' => 1, 'judul' => 'Hibah Dibuka', 'isi' => '<p>Silakan <strong>daftar</strong></p>',
        'created_at' => '2026-01-05 00:00:00', 'updated_at' => '2026-01-05 00:00:00']]);
    putLegacy('private/posts/panduan.pdf', '%PDF-1.4 panduan');
    legacyInsert('post_files', [['id' => 1, 'post_id' => 3, 'post_file_status_id' => 1, 'file_path' => 'private/posts/panduan.pdf', 'created_at' => '2026-01-05 00:00:00']]);
    legacyInsert('user_activity_logs', [
        ['id' => 1, 'user_id' => 1, 'url' => 'https://simpas.itk.ac.id/user/luaran', 'method' => 'POST', 'created_at' => '2026-05-02 00:00:00'],
        ['id' => 2, 'user_id' => 1, 'url' => 'https://simpas.itk.ac.id/user/luaran', 'method' => 'GET', 'created_at' => '2026-05-02 00:00:00'],
    ]);
}

/**
 * @return list<array{step: string, code: string, source_table: string, source_id: int|null, detail: string}>
 */
function outputAnnouncementVerifyFindings(): array
{
    $path = collect(Storage::disk('local')->files('legacy-migration'))
        ->first(fn (string $path): bool => str_starts_with($path, 'legacy-migration/verify-') && str_ends_with($path, '.json'));
    // B39 — laporan yang tidak ada gagal dengan pesan jelas, bukan TypeError.
    expect($path)->toBeString('laporan verify JSON tidak ditulis');
    $report = json_decode(Storage::disk('local')->get($path) ?? '', true);
    expect($report)->toBeArray('laporan verify JSON tidak terbaca');

    return $report['findings'];
}

it('shows the proposer their migrated outputs', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $proposer = User::where('email', 'dosen@itk.test')->sole();
    $groups = ResearcherOutputList::run($proposer);
    $output = ResearchOutput::query()->sole();
    $file = DB::table('research_output_files')->where('research_output_id', $output->id)->sole();
    expect($groups)->toHaveCount(1)
        ->and($groups[0]->submissionId)->toBe(FormSubmission::query()->where('legacy_id', 12)->value('id'))
        ->and($groups[0]->outputs)->toHaveCount(1)
        ->and($groups[0]->outputs[0]->fileCount)->toBe(1)
        ->and($file->original_name)->toBe('Bukti HKI 1.pdf');

    $this->actingAs($proposer)->get(route('research-outputs.files.show', ['output' => $output->id, 'file' => $file->id]))
        ->assertOk()->assertDownload('Bukti HKI 1.pdf');
});

it('shows a guest the migrated announcement with its attachment', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $announcement = Announcement::query()->sole();
    $path = (string) DB::table('announcement_files')->where('announcement_id', $announcement->id)->value('file_path');
    $this->get(route('announcements.detail', $announcement))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Announcement/ShowPage')
            ->where('announcement.title', 'Hibah Dibuka')
            ->where('announcement.files.0.name', 'Lampiran 1.pdf')
            ->where('announcement.files.0.url', Storage::disk('public')->url($path)));
    expect(Storage::disk('public')->get($path))->toBe('%PDF-1.4 panduan');
});

it('passes verification on a clean fixture', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $exitCode = Artisan::call('legacy:verify');

    $blocking = array_filter(outputAnnouncementVerifyFindings(), static fn (array $finding): bool => in_array($finding['code'], ['invariant_violation', 'unexplained_difference'], true));
    expect(array_values($blocking))->toBe([])->and($exitCode)->toBe(0);
});

it('[BR-RO-09] fails verification when a mapped output key comes out blank', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);
    $output = ResearchOutput::query()->sole();
    DB::table('research_outputs')->where('id', $output->id)->update(['metadata' => json_encode([...($output->metadata ?? []), 'title' => null], JSON_THROW_ON_ERROR)]);

    $exitCode = Artisan::call('legacy:verify');

    $violations = array_values(array_filter(outputAnnouncementVerifyFindings(), static fn (array $finding): bool => $finding['code'] === 'invariant_violation'));
    expect(array_column($violations, 'detail'))->toBe(['BR-RO-09: isian wajib kosong tanpa temuan invalid_value: title'])
        ->and($exitCode)->toBe(1);
});

it('[BR-RO-09] passes verification for a v1 meeting without a year', function () {
    legacyInsert('meeting_histories', [['id' => 3, 'submission_id' => 12, 'judul' => 'Seminar Uji', 'tahun' => '', 'created_at' => '2026-05-02 00:00:00']]);
    $this->artisan('legacy:migrate')->assertExitCode(0);
    $meeting = (int) DB::table('legacy_id_maps')->where('source_table', 'meeting_histories')->where('source_id', 3)->value('target_id');

    $exitCode = Artisan::call('legacy:verify');

    $lines = array_map(static fn (array $finding): string => "{$finding['code']} #{$finding['source_id']}: {$finding['detail']}", array_values(array_filter(
        outputAnnouncementVerifyFindings(),
        static fn (array $finding): bool => $finding['source_table'] === 'research_outputs' && $finding['source_id'] === $meeting,
    )));
    expect($lines)->toBe([
        "accepted_exception #{$meeting}: BR-RO-09: isian wajib tanpa sumber v1: meeting_type",
        "accepted_exception #{$meeting}: BR-RO-09: nilai v1 kosong atau tidak sah, dikosongkan: year",
    ])->and($exitCode)->toBe(0);
});

it('archives every source table at most once', function () {
    $this->artisan('legacy:migrate')->assertExitCode(0);

    $duplicates = DB::table('legacy_records')->select('source_table', 'source_id')->groupBy('source_table', 'source_id')->havingRaw('count(*) > 1')->count();
    $archived = DB::table('legacy_records')->whereIn('source_table', ['intellectual_properties', 'intellectual_property_files', 'posts', 'post_files', 'user_activity_logs'])
        ->groupBy('source_table')->orderBy('source_table')->selectRaw('source_table, count(*) as n')->pluck('n', 'source_table')->all();
    expect($duplicates)->toBe(0)
        ->and($archived)->toBe(['intellectual_properties' => 1, 'intellectual_property_files' => 1, 'post_files' => 1, 'posts' => 1])
        ->and(DB::table('activity_log')->where('description', 'Aktivitas SIMPAS v1 (POST)')->count())->toBe(1);
});
