<?php

// tests/Support/LegacyFixture.php
//
// Harness test migrasi v1: koneksi `legacy` diarahkan ke SQLite :memory: dan
// tabelnya dibuat dari daftar kolom dump asli (tests/Fixtures/legacy/columns.php).
// Hanya nama tabel dan kolom yang disimpan di repo, tidak ada baris data.

use App\LegacyMigration\ArchiveWriter;
use App\LegacyMigration\Files\LegacyFiles;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Step;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

function legacyFixture(string ...$tables): void
{
    config(['database.connections.'.LegacySource::CONNECTION => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => false,
    ]]);
    DB::purge(LegacySource::CONNECTION);

    $columns = legacyColumns();

    foreach ($tables as $table) {
        if (!array_key_exists($table, $columns)) {
            throw new InvalidArgumentException("Tabel v1 tidak dikenal: {$table}");
        }

        Schema::connection(LegacySource::CONNECTION)->create($table, function (Blueprint $blueprint) use ($columns, $table) {
            foreach ($columns[$table] as $column) {
                if ($column === 'id') {
                    $blueprint->integer('id')->primary();

                    continue;
                }
                $blueprint->addColumn('text', $column)->nullable();
            }
        });
    }
}

/**
 * Kolom yang tidak disebut diisi null.
 *
 * @param  list<array<string, scalar|null>>  $rows
 */
function legacyInsert(string $table, array $rows): void
{
    $columns = legacyColumns();

    foreach ($rows as $row) {
        $full = [];
        foreach ($columns[$table] as $column) {
            $full[$column] = $row[$column] ?? null;
        }
        DB::connection(LegacySource::CONNECTION)->table($table)->insert($full);
    }
}

/**
 * Langkah palsu yang hanya mencatat namanya ke $ran.
 *
 * @param  list<string>  $ran
 */
function fakeStep(string $name, array &$ran): Step
{
    return new class($name, $ran) implements Step
    {
        /** @param list<string> $ran */
        public function __construct(private readonly string $name, private array &$ran) {}

        public function name(): string
        {
            return $this->name;
        }

        public function run(MigrationContext $context): void
        {
            $this->ran[] = $this->name;
        }
    };
}

function legacyContext(?MigrationReport $report = null, ?RuleBook $rules = null): MigrationContext
{
    $report ??= new MigrationReport;

    return new MigrationContext(
        app(LegacySource::class),
        app(IdMap::class),
        new ArchiveWriter($report),
        $report,
        $rules ?? RuleBook::empty(),
        new LegacyFiles(legacyStorage(), Storage::fake('local'), $report),
    );
}

/**
 * Akar salinan storage v1 untuk test ini (direktori tmp kosong, dibuang saat proses selesai).
 */
function legacyStorage(): string
{
    $key = 'legacy.test.storage';
    if (!app()->bound($key)) {
        $root = sys_get_temp_dir().'/legacy-storage-'.uniqid('', true);
        File::ensureDirectoryExists($root);
        legacyStorageRoots($root);
        app()->instance($key, $root);
    }

    $root = app($key);
    if (!is_string($root)) {
        throw new LogicException('Akar storage v1 test tidak valid');
    }

    return $root;
}

/**
 * Mengumpulkan akar tmp dan membuang semuanya dalam satu shutdown function. Closure tidak boleh
 * memakai container: saat shutdown aplikasi sudah dibongkar.
 *
 * @return list<string>
 */
function legacyStorageRoots(?string $add = null): array
{
    static $roots = [];
    static $registered = false;

    if ($add !== null) {
        $roots[] = $add;
    }
    if (!$registered) {
        $registered = true;
        register_shutdown_function(static function () use (&$roots): void {
            $files = new Filesystem;
            foreach ($roots as $root) {
                $files->deleteDirectory($root);
            }
        });
    }

    return $roots;
}

function putLegacy(string $relativePath, string $bytes): void
{
    $file = legacyStorage().'/'.$relativePath;
    File::ensureDirectoryExists(dirname($file));
    File::put($file, $bytes);
}

function pngBytes(): string
{
    return imageBytes(static fn ($image): bool => imagepng($image));
}

/**
 * JPEG valid; $minBytes menambah byte sesudah penanda akhir gambar supaya cukup besar (kasus lebih dari 2 MB).
 */
function jpgBytes(int $minBytes = 0): string
{
    $bytes = imageBytes(static fn ($image): bool => imagejpeg($image));

    return $bytes.str_repeat("\0", max(0, $minBytes - strlen($bytes)));
}

/**
 * @param  callable(GdImage): bool  $encode
 */
function imageBytes(callable $encode): string
{
    $image = imagecreatetruecolor(1, 1);
    if ($image === false) {
        throw new RuntimeException('GD tidak bisa membuat gambar');
    }
    ob_start();
    $encode($image);
    $bytes = ob_get_clean();
    if ($bytes === false) {
        throw new RuntimeException('GD tidak menghasilkan byte');
    }

    return $bytes;
}

/**
 * Id sumber dari semua temuan satu kode, berurutan seperti dilaporkan.
 *
 * @return list<int>
 */
function ids(MigrationReport $report, FindingCode $code): array
{
    $ids = [];
    foreach ($report->findingsOf($code) as $finding) {
        if ($finding->sourceId !== null) {
            $ids[] = $finding->sourceId;
        }
    }

    return $ids;
}

/**
 * @return array<string, list<string>>
 */
function legacyColumns(): array
{
    return require __DIR__.'/../Fixtures/legacy/columns.php';
}

/**
 * Menjalankan satu pemeriksaan legacy:verify atas laporan migrasi $migrateJson (bawaan: laporan kosong).
 */
function legacyVerify(VerifyCheck $check, ?string $migrateJson = null, ?RuleBook $rules = null): MigrationReport
{
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');
    $migrate = MigrateReportJson::fromJson($migrateJson ?? (new MigrationReport)->toJson());
    $check->run(new VerifyContext(app(LegacySource::class), $report, $migrate, $rules ?? RuleBook::empty()));

    return $report;
}

/**
 * "{tabel}#{id}: {detail}" untuk setiap temuan satu kode, berurutan seperti dilaporkan.
 *
 * @return list<string>
 */
function verifyLines(MigrationReport $report, FindingCode $code): array
{
    return array_map(static fn (Finding $finding): string => "{$finding->reference()}: {$finding->detail}", $report->findingsOf($code));
}
