<?php

use App\LegacyMigration\Exceptions\MissingMigrateReport;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyChecks;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Laporan migrasi pengajuan 3 → $written dengan satu temuan lewati.
 */
function verifyCommandMigrate(int $written): MigrationReport
{
    $migrate = new MigrationReport;
    $migrate->count(new RowCount('pengajuan', 'submissions', 3, 'form_submissions', $written));
    $migrate->add(new Finding('pengajuan', FindingCode::OrphanReference, 'submissions', 5, 'periode tidak dimigrasikan'));

    return $migrate;
}

function verifyCommandMarkdown(): string
{
    $files = array_values(array_filter(
        Storage::disk('local')->files('legacy-migration'),
        static fn (string $path): bool => str_starts_with($path, 'legacy-migration/verify-') && str_ends_with($path, '.md'),
    ));
    expect($files)->toHaveCount(1);

    return (string) Storage::disk('local')->get($files[0]);
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    legacyFixture('submissions', 'submission_statuses', 'submission_budget_plans');
});

it('flags rows lost without a finding and exits 1', function () {
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', verifyCommandMigrate(1)->toJson());

    $this->artisan('legacy:verify')->assertExitCode(1);

    expect(verifyCommandMarkdown())->toStartWith('# Laporan pemeriksaan migrasi v1')
        ->toContain('- submissions: 1 baris submissions hilang tanpa temuan');
});

it('exits 0 when every difference is explained', function () {
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', verifyCommandMigrate(2)->toJson());

    $this->artisan('legacy:verify')->assertExitCode(0);
});

it('[B37] records an invalid rules file as a failure and runs no check', function () {
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', verifyCommandMigrate(1)->toJson());
    $databasePath = sys_get_temp_dir().'/legacy-verify-db-'.uniqid();
    File::ensureDirectoryExists($databasePath.'/legacy');
    File::put($databasePath.'/legacy/rules.php', '<?php return "bukan array";');
    app()->useDatabasePath($databasePath);

    $this->artisan('legacy:verify')->assertExitCode(1);

    File::deleteDirectory($databasePath);
    expect(verifyCommandMarkdown())->toContain('- berkas-aturan: ')
        ->not->toContain('hilang tanpa temuan');
});

it('reads the newest migrate report by default', function () {
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', verifyCommandMigrate(2)->toJson());
    Storage::disk('local')->put('legacy-migration/migrate-20261102-000000.json', verifyCommandMigrate(1)->toJson());
    Storage::disk('local')->put('legacy-migration/profile-20261103-000000.json', verifyCommandMigrate(2)->toJson());

    $this->artisan('legacy:verify')->assertExitCode(1);

    expect(verifyCommandMarkdown())->toContain('| pengajuan | submissions | 3 | form_submissions | 1 |');
});

it('reads the migrate report given by path', function () {
    $path = sys_get_temp_dir().'/legacy-verify-'.uniqid().'.json';
    File::put($path, verifyCommandMigrate(1)->toJson());
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', verifyCommandMigrate(2)->toJson());

    $this->artisan('legacy:verify', ['--migrate-report' => $path])->assertExitCode(1);

    File::delete($path);
});

it('fails with a report when no migrate report exists', function () {
    $this->artisan('legacy:verify')->assertExitCode(1);

    expect(verifyCommandMarkdown())->toContain('- laporan-migrasi: '.MissingMigrateReport::class.': laporan legacy:migrate tidak ditemukan');
});

it('fails with a report when the migrate report is malformed', function () {
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', '{"counts": []}');

    $this->artisan('legacy:verify')->assertExitCode(1);

    expect(verifyCommandMarkdown())->toContain(MissingMigrateReport::class.': laporan legacy:migrate tidak sah: findings bukan daftar');
});

it('exits 1 when the migrate report recorded a failure', function () {
    $migrate = verifyCommandMigrate(2);
    $migrate->fail('pengajuan', 'RuntimeException');
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', $migrate->toJson());

    $this->artisan('legacy:verify')->assertExitCode(1);

    expect(verifyCommandMarkdown())->toContain('- laporan-migrasi: laporan legacy:migrate mencatat kegagalan');
});

it('keeps running other checks after one throws', function () {
    Storage::disk('local')->put('legacy-migration/migrate-20261101-000000.json', verifyCommandMigrate(2)->toJson());
    $ran = new ArrayObject;
    app()->instance(VerifyChecks::class, new class($ran) extends VerifyChecks
    {
        /** @param ArrayObject<int, string> $ran */
        public function __construct(private readonly ArrayObject $ran) {}

        public function all(): array
        {
            $ran = $this->ran;

            return [
                new class implements VerifyCheck
                {
                    public function name(): string
                    {
                        return 'cek-palsu';
                    }

                    public function run(VerifyContext $c): void
                    {
                        throw new RuntimeException('rusak');
                    }
                },
                new class($ran) implements VerifyCheck
                {
                    /** @param ArrayObject<int, string> $ran */
                    public function __construct(private readonly ArrayObject $ran) {}

                    public function name(): string
                    {
                        return 'cek-berikut';
                    }

                    public function run(VerifyContext $c): void
                    {
                        $this->ran[] = $this->name();
                    }
                },
            ];
        }
    });

    $this->artisan('legacy:verify')->assertExitCode(1);

    expect($ran->getArrayCopy())->toBe(['cek-berikut'])
        ->and(verifyCommandMarkdown())->toContain('- cek-palsu: RuntimeException');
});

it('runs the invariants and the owner samples after reconciliation', function () {
    $names = array_map(static fn (VerifyCheck $check): string => $check->name(), app(VerifyChecks::class)->all());

    expect(array_slice($names, -7))->toBe([
        'invarian-pengajuan', 'invarian-review', 'invarian-akses', 'invarian-luaran', 'invarian-akun', 'invarian-pengumuman', 'contoh-uji-pemilik',
    ])->and($names[count($names) - 8])->toBe('rekonsiliasi-tabel');
});
