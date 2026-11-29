<?php

use App\LegacyMigration\Exceptions\InvalidRule;
use App\LegacyMigration\Exceptions\InvalidStorageRoot;
use App\LegacyMigration\Exceptions\UnknownStep;
use App\LegacyMigration\IdMap;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

function migrateMarkdown(): string
{
    $markdown = array_values(array_filter(
        Storage::disk('local')->files('legacy-migration'),
        fn (string $path): bool => str_ends_with($path, '.md'),
    ));
    expect($markdown)->toHaveCount(1);

    return (string) Storage::disk('local')->get($markdown[0]);
}

beforeEach(fn () => config(['legacy.storage_path' => legacyStorage()]));

it('writes a failure entry and exits 1 for an unknown --until', function () {
    Storage::fake('local');

    $this->artisan('legacy:migrate', ['--until' => 'salah'])
        ->expectsOutputToContain('Langkah tidak dikenal: salah')
        ->assertExitCode(1);

    expect(migrateMarkdown())->toStartWith('# Laporan migrasi v1')
        ->toContain('- persiapan: '.UnknownStep::class.': Langkah tidak dikenal: salah');
});

it('writes a failure entry and exits 1 for an invalid rules file', function () {
    Storage::fake('local');
    $databasePath = sys_get_temp_dir().'/legacy-db-path-'.uniqid();
    File::ensureDirectoryExists($databasePath.'/legacy');
    File::put($databasePath.'/legacy/rules.php', '<?php return "bukan array";');
    app()->useDatabasePath($databasePath);

    $this->artisan('legacy:migrate')
        ->expectsOutputToContain('berkas aturan: harus mengembalikan array')
        ->assertExitCode(1);

    File::deleteDirectory($databasePath);
    expect(migrateMarkdown())->toContain('- persiapan: '.InvalidRule::class.': berkas aturan: harus mengembalikan array');
});

it('records an invalid schemes file as a preparation failure', function () {
    Storage::fake('local');
    $databasePath = sys_get_temp_dir().'/legacy-db-path-'.uniqid();
    File::ensureDirectoryExists($databasePath.'/legacy');
    File::copy(database_path('legacy/rules.php'), $databasePath.'/legacy/rules.php');
    File::put($databasePath.'/legacy/schemes.php', "<?php return [7 => ['max_budget' => '1 juta', 'max_members' => 3, 'duration_months' => 12]];");
    app()->useDatabasePath($databasePath);

    $this->artisan('legacy:migrate')->assertExitCode(1);

    File::deleteDirectory($databasePath);
    expect(migrateMarkdown())->toContain('- persiapan: '.InvalidRule::class)
        ->not->toContain('berkas aturan');
});

it('succeeds on an empty target and writes the report', function () {
    Storage::fake('local');
    $this->seed(OrganizationSeeder::class);
    legacyFixture('faculties', 'study_programs');

    $this->artisan('legacy:migrate', ['--until' => 'organisasi'])->assertExitCode(0);

    expect(Storage::disk('local')->files('legacy-migration'))->toHaveCount(2);
});

it('still writes the report and exits 1 when the target is not empty', function () {
    Storage::fake('local');
    app(IdMap::class)->record('users', 1, 'users', 1);

    $this->artisan('legacy:migrate')
        ->expectsOutputToContain('Target tidak kosong')
        ->assertExitCode(1);

    expect(Storage::disk('local')->files('legacy-migration'))->toHaveCount(2);
});

it('fails preparation when the v1 storage path is not configured', function () {
    Storage::fake('local');
    config(['legacy.storage_path' => null]);

    $this->artisan('legacy:migrate')->assertExitCode(1);

    expect(migrateMarkdown())->toContain('- persiapan: '.InvalidStorageRoot::class);
});
