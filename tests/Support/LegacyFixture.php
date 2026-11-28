<?php

// tests/Support/LegacyFixture.php
//
// Harness test migrasi v1: koneksi `legacy` diarahkan ke SQLite :memory: dan
// tabelnya dibuat dari daftar kolom dump asli (tests/Fixtures/legacy/columns.php).
// Hanya nama tabel dan kolom yang disimpan di repo, tidak ada baris data.

use App\LegacyMigration\ArchiveWriter;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Step;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

function legacyContext(?MigrationReport $report = null): MigrationContext
{
    $report ??= new MigrationReport;

    return new MigrationContext(
        app(LegacySource::class),
        app(IdMap::class),
        new ArchiveWriter($report),
        $report,
        RuleBook::empty(),
    );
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
