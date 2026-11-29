<?php

use App\LegacyMigration\Exceptions\DuplicateEmail;
use App\LegacyMigration\MigrationRunner;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateUsers;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Cache\Events\ForgettingKey;
use Illuminate\Cache\Events\KeyForgetFailed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    legacyFixture('users', 'user_profiles', 'user_statuses', 'roles', 'submissions', 'submission_members');
    legacyInsert('user_statuses', [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Diblokir']]);
    legacyInsert('roles', [['id' => 1, 'nama' => 'Super Admin'], ['id' => 2, 'nama' => 'Admin'], ['id' => 6, 'nama' => 'Dosen']]);
});

/**
 * @param  array<string, scalar|null>  $overrides
 */
function legacyUser(int $id, array $overrides = [], ?string $profileName = null): void
{
    legacyInsert('users', [array_merge([
        'id' => $id,
        'email' => "user{$id}@itk.test",
        'password' => password_hash('lama-rahasia', PASSWORD_BCRYPT),
        'remember_token' => 'token-rahasia',
        'last_session_id' => 'sesi-rahasia',
        'user_status_id' => 1,
        'role_id' => 6,
        'email_verified_at' => '2025-01-19 13:07:17',
        'created_at' => '2025-01-19 13:07:17',
    ], $overrides)]);
    if ($profileName !== null) {
        legacyInsert('user_profiles', [['id' => $id * 10, 'user_id' => $id, 'nama' => $profileName]]);
    }
}

it('logs a migrated user in with the v1 password', function () {
    legacyUser(5, [], 'Dosen Uji');
    app(MigrateUsers::class)->run(legacyContext());

    expect(Auth::attempt(['email' => 'user5@itk.test', 'password' => 'lama-rahasia']))->toBeTrue()
        ->and(User::sole())->name->toBe('Dosen Uji')->is_active->toBeTrue()
        ->and(User::sole()->getRoleNames()->all())->toBe(['researcher'])
        ->and(DB::table('users')->value('remember_token'))->toBeNull()
        ->and(DB::table('users')->value('created_at'))->toBe('2025-01-19 21:07:17');
});

it('lowercases a mixed-case email so it logs in with the lowercase form and reports it', function () {
    legacyUser(5, ['email' => ' Dosen.Uji@ITK.test '], 'Dosen Uji');
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    expect(Auth::attempt(['email' => 'dosen.uji@itk.test', 'password' => 'lama-rahasia']))->toBeTrue()
        ->and(User::sole()->email)->toBe('dosen.uji@itk.test')
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([5]);
});

it('does not report an email that is already lowercase', function () {
    legacyUser(5, [], 'Dosen Uji');
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    expect(ids($context->report, FindingCode::DerivedValue))->toBe([]);
});

it('fails with ids only when two users collide after lowercasing', function () {
    legacyUser(5, ['email' => 'Kembar@itk.test'], 'Satu');
    legacyUser(6, ['email' => 'kembar@itk.test'], 'Dua');

    try {
        app(MigrateUsers::class)->run(legacyContext());
    } catch (DuplicateEmail $e) {
        expect($e->getMessage())->toContain('#5, #6')->not->toContain('kembar');

        return;
    }
    $this->fail('DuplicateEmail tidak dilempar');
});

it('keeps a blocked user inactive', function () {
    legacyUser(5, ['user_status_id' => 2], 'Dosen Uji');
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    expect(User::sole()->is_active)->toBeFalse()
        ->and($context->report->findings())->toBe([]);
});

it('reports an unknown status and deactivates the user', function () {
    legacyUser(5, ['user_status_id' => 9], 'Dosen Uji');
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    expect(User::sole()->is_active)->toBeFalse()
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([5]);
});

it('migrates an unverified registrant as a fresh v2 registration', function () {
    legacyUser(7, ['user_status_id' => null, 'role_id' => null, 'email_verified_at' => null], 'Pendaftar');
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    $user = User::sole();
    expect($user->is_active)->toBeTrue()
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->getRoleNames()->all())->toBe(['researcher'])
        ->and(ids($context->report, FindingCode::UnverifiedRegistration))->toBe([7])
        ->and(ids($context->report, FindingCode::UserWithoutRole))->toBe([]);
});

it('fills a missing verification date for an active account', function () {
    legacyUser(5, ['email_verified_at' => null], 'Dosen Uji');
    app(MigrateUsers::class)->run(legacyContext());

    expect(User::sole()->email_verified_at)->not->toBeNull();
});

it('maps admin roles and gives an operator who submitted the researcher role too', function () {
    legacyUser(1, ['role_id' => 1], 'Super');
    legacyUser(2, ['role_id' => 2], 'Operator Pengusul');
    legacyUser(3, ['role_id' => 2], 'Operator Anggota');
    legacyUser(4, ['role_id' => 2], 'Operator Murni');
    legacyInsert('submissions', [['id' => 1, 'user_profile_id' => 20]]);
    legacyInsert('submission_members', [['id' => 1, 'submission_id' => 1, 'user_profile_id' => 30]]);
    app(MigrateUsers::class)->run(legacyContext());

    $roles = static fn (string $email): array => User::where('email', $email)->sole()->getRoleNames()->sort()->values()->all();
    expect($roles('user1@itk.test'))->toBe(['admin'])
        ->and($roles('user2@itk.test'))->toBe(['operator', 'researcher'])
        ->and($roles('user3@itk.test'))->toBe(['operator', 'researcher'])
        ->and($roles('user4@itk.test'))->toBe(['operator']);
});

it('reports an account without a role and an unknown role, and gives them no role', function () {
    legacyUser(5, ['role_id' => null], 'Tanpa Peran');
    legacyUser(6, ['role_id' => 99], 'Peran Asing');
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    expect(DB::table('model_has_roles')->count())->toBe(0)
        ->and(ids($context->report, FindingCode::UserWithoutRole))->toBe([5])
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([6]);
});

it('names a profileless user from the email local part and reports it', function () {
    legacyUser(5, ['email' => ' tanpa.profil@itk.test ']);
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    expect(User::sole())->name->toBe('tanpa.profil')->email->toBe('tanpa.profil@itk.test')
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([5]);
});

it('maps ids and counts rows', function () {
    legacyUser(5, [], 'Dosen Uji');
    $context = legacyContext();
    app(MigrateUsers::class)->run($context);

    expect($context->ids->require('users', 5, 'users'))->toBe(User::sole()->id)
        ->and(json_decode($context->report->toJson(), true)['counts'][0])->toMatchArray(['source_table' => 'users', 'source_rows' => 1, 'target_rows' => 1]);
});

it('never archives secrets', function () {
    legacyUser(5, [], 'Dosen Uji');
    app(MigrateUsers::class)->run(legacyContext());

    $payload = DB::table('legacy_records')->where('source_table', 'users')->value('payload');
    expect($payload)->toContain('user5@itk.test')
        ->not->toContain('$2y$')->not->toContain('password')->not->toContain('remember_token')
        ->not->toContain('rahasia');
});

it('skips a user listed in the rule book', function () {
    legacyUser(5, [], 'Dosen Uji');
    $context = legacyContext(rules: RuleBook::fromArray(['skip' => ['users' => [5 => 'duplikat']], 'fix' => []]));
    app(MigrateUsers::class)->run($context);

    expect(User::count())->toBe(0)
        ->and(ids($context->report, FindingCode::SkippedByRule))->toBe([5])
        ->and(DB::table('legacy_records')->where('source_table', 'users')->count())->toBe(1);
});

it('archives the role and status lookup tables', function () {
    legacyUser(5, [], 'Dosen Uji');
    app(MigrateUsers::class)->run(legacyContext());

    expect(DB::table('legacy_records')->where('source_table', 'roles')->count())->toBe(3)
        ->and(DB::table('legacy_records')->where('source_table', 'user_statuses')->count())->toBe(2);
});

it('fires no model events or notifications', function () {
    legacyUser(5, ['role_id' => 2], 'Operator');
    Notification::fake();
    // Pengecualian hanya derau terukur: boot model User dan event cache dari forgetCachedPermissions().
    Event::fakeExcept([
        'eloquent.booting: '.User::class,
        'eloquent.booted: '.User::class,
        ForgettingKey::class,
        KeyForgetFailed::class,
    ]);
    app(MigrateUsers::class)->run(legacyContext());

    Notification::assertNothingSent();
    Event::assertNothingDispatched();
    expect(User::count())->toBe(1);
});

it('runs through the migration runner', function () {
    legacyUser(5, [], 'Dosen Uji');
    $report = app(MigrationRunner::class)->run([app(MigrateUsers::class)], legacyContext());

    expect(User::count())->toBe(1)->and($report->findings())->toBe([]);
});
