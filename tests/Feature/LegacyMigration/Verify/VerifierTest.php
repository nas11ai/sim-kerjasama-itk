<?php

// B38 — tiap pemeriksaan legacy:verify di transaksinya sendiri: galat SQL satu pemeriksaan tidak membatalkan yang lain.

use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Verify\MigrateReportJson;
use App\LegacyMigration\Verify\Verifier;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyChecks;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\DB;

function verifierCheck(string $name, Closure $run): VerifyCheck
{
    return new class($name, $run) implements VerifyCheck
    {
        public function __construct(private readonly string $label, private readonly Closure $body) {}

        public function name(): string
        {
            return $this->label;
        }

        public function run(VerifyContext $c): void
        {
            ($this->body)($c);
        }
    };
}

it('[B38] keeps running the next check after one fails with an SQL error', function () {
    legacyFixture('users');
    $checks = [
        verifierCheck('rusak', static fn () => DB::select('select * from tabel_yang_tidak_ada')),
        verifierCheck('sehat', static function (VerifyContext $c): void {
            $c->report->add(new Finding('sehat', FindingCode::OwnerSample, 'users', DB::table('users')->count(), 'kueri sesudah galat tetap jalan'));
        }),
    ];
    app()->instance(VerifyChecks::class, new class($checks) extends VerifyChecks
    {
        /** @param list<VerifyCheck> $checks */
        public function __construct(private readonly array $checks) {}

        public function all(): array
        {
            return $this->checks;
        }
    });
    $report = new MigrationReport('Laporan pemeriksaan migrasi v1');

    app(Verifier::class)->run(new VerifyContext(app(LegacySource::class), $report, MigrateReportJson::fromJson((new MigrationReport)->toJson()), RuleBook::empty()));

    $json = json_decode($report->toJson(), true);
    expect(array_column($json['failures'], 'step'))->toBe(['rusak'])
        ->and(array_map(static fn (Finding $f): string => $f->step, $report->findingsOf(FindingCode::OwnerSample)))->toBe(['sehat']);
});
