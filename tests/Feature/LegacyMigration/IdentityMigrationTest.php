<?php

use App\LegacyMigration\SchemeLimits;
use App\Models\Reviewer;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Satu fixture kecil berisi semua tabel v1 yang dibaca keenam langkah identitas (jalan sampai `reviewer`).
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
        'users', 'user_profiles', 'user_statuses', 'roles', 'reviewers', 'reviewer_statuses', 'reviewer_roles',
    );
    legacyInsert('faculties', [['id' => 2, 'nama' => 'Jurusan Teknik Elektro, Informatika, dan Bisnis']]);
    legacyInsert('study_programs', [['id' => 11, 'faculty_id' => 2, 'nama' => 'Informatika']]);
    legacyInsert('budget_plan_components', [['id' => 1, 'nama' => 'Perjalanan', 'is_active' => 1, 'created_at' => '2024-01-02 03:04:05', 'updated_at' => '2024-01-02 03:04:05']]);
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Baru', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
    legacyInsert('scheme_types', [['id' => 3, 'nama' => 'Penelitian', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']]);
    legacyInsert('schemes', [['id' => 51, 'scheme_type_id' => 3, 'submission_type_id' => 1, 'nama' => 'Penelitian Mandiri', 'is_active' => 1, 'created_at' => '2024-02-03 04:05:06', 'updated_at' => '2024-03-04 05:06:07']]);
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Diblokir']]);
    legacyInsert('roles', [['id' => 6, 'nama' => 'Dosen']]);
    legacyInsert('reviewer_statuses', [['id' => 1, 'nama' => 'Aktif']]);

    $password = password_hash('lama-rahasia', PASSWORD_BCRYPT);
    putLegacy('private/avatar/50/a.jpg', jpgBytes());
    legacyInsert('users', [
        ['id' => 1, 'email' => 'dosen@itk.test', 'password' => $password, 'user_status_id' => 1, 'role_id' => 6, 'email_verified_at' => '2025-01-19 13:07:17', 'created_at' => '2025-01-19 13:07:17'],
        ['id' => 2, 'email' => 'diblokir@itk.test', 'password' => $password, 'user_status_id' => 2, 'role_id' => 6, 'email_verified_at' => '2025-01-19 13:07:17', 'created_at' => '2025-01-19 13:07:17'],
        ['id' => 3, 'email' => 'baru@itk.test', 'password' => $password, 'user_status_id' => null, 'role_id' => 6, 'created_at' => '2025-01-19 13:07:17'],
    ]);
    legacyInsert('user_profiles', [
        ['id' => 50, 'user_id' => 1, 'study_program_id' => 11, 'nama' => 'Dosen Uji', 'avatar_file_path' => 'private/avatar/50/a.jpg', 'created_at' => '2025-01-19 13:07:17'],
        ['id' => 51, 'user_id' => 2, 'nama' => 'Dosen Diblokir', 'created_at' => '2025-01-19 13:07:17'],
        ['id' => 52, 'user_id' => 3, 'nama' => 'Pendaftar Baru', 'created_at' => '2025-01-19 13:07:17'],
    ]);
    legacyInsert('reviewers', [['id' => 1, 'user_profile_id' => 50, 'reviewer_status_id' => 1, 'tahun' => '2026', 'created_at' => '2026-01-05 04:00:00', 'updated_at' => '2026-01-06 04:00:00']]);
});

it('migrates identity end to end and the old password works', function () {
    $this->artisan('legacy:migrate', ['--until' => 'reviewer'])->assertExitCode(0);

    $migrated = User::where('email', 'dosen@itk.test')->sole();
    $markdown = Storage::disk('local')->get(collect(Storage::disk('local')->files('legacy-migration'))->first(fn (string $path): bool => str_ends_with($path, '.md')));
    $json = json_decode((string) Storage::disk('local')->get(collect(Storage::disk('local')->files('legacy-migration'))->first(fn (string $path): bool => str_ends_with($path, '.json'))), true);

    expect(Auth::attempt(['email' => 'dosen@itk.test', 'password' => 'lama-rahasia']))->toBeTrue()
        ->and($migrated->name)->toBe('Dosen Uji')
        ->and(Reviewer::sole()->user_id)->toBe($migrated->id)
        ->and(DB::table('user_profiles')->where('user_id', $migrated->id)->value('organization_id'))->not->toBeNull()
        ->and(DB::table('user_profiles')->where('user_id', $migrated->id)->value('photo_path'))->toBe('legacy/avatar/50/a.jpg')
        ->and(Storage::disk('local')->exists('legacy/avatar/50/a.jpg'))->toBeTrue()
        ->and($markdown)->toContain('Hitungan sumber dan target')
        ->and(array_values(array_unique(array_column($json['counts'], 'source_table'))))
        ->toContain('faculties', 'budget_plan_components', 'schemes', 'users', 'user_profiles', 'reviewers')
        ->and(DB::table('schemes')->count())->toBe(1);
});

it('rejects a blocked v1 account at the v2 login form', function () {
    $this->artisan('legacy:migrate', ['--until' => 'reviewer'])->assertExitCode(0);

    $this->post('/login', ['email' => 'diblokir@itk.test', 'password' => 'lama-rahasia'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('sends an unverified registrant to email verification', function () {
    $this->artisan('legacy:migrate', ['--until' => 'reviewer'])->assertExitCode(0);

    $this->post('/login', ['email' => 'baru@itk.test', 'password' => 'lama-rahasia']);
    $this->get('/dashboard')->assertRedirect(route('verification.notice'));
});
