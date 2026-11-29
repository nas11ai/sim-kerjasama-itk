<?php

use App\Data\Reporting\AuditFilters;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateActivityLogs;
use App\Models\User;
use App\Queries\Reporting\AuditLogList;
use App\Support\Audit\AuditScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

function migrateActivityLogsFixture(): User
{
    legacyFixture('user_activity_logs');
    $user = User::factory()->create();
    app(IdMap::class)->record('users', 7, 'users', $user->id);

    return $user;
}

/**
 * @param  array<string, string|int|null>  $override
 */
function migrateActivityLogsRow(int $id, string $method, array $override = []): void
{
    legacyInsert('user_activity_logs', [[
        'id' => $id, 'user_id' => 7, 'url' => 'https://simpas.itk.ac.id/user/praPengajuan?nama=x', 'method' => $method,
        'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-02-01 03:00:00', ...$override,
    ]]);
}

function migrateActivityLogsRun(?RuleBook $rules = null): MigrationContext
{
    $context = legacyContext(null, $rules);
    (new MigrateActivityLogs)->run($context);

    return $context;
}

it('writes state changing v1 requests to the audit log', function () {
    $user = migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'POST');
    migrateActivityLogsRow(2, 'delete', ['url' => '/x/1#frag']);

    $context = migrateActivityLogsRun();

    $rows = DB::table('activity_log')->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->log_name)->toBe('audit')
        ->and($rows[0]->description)->toBe('Aktivitas SIMPAS v1 (POST)')
        ->and(json_decode($rows[0]->properties, true))->toBe(['legacy_id' => 1, 'method' => 'POST', 'path' => '/user/praPengajuan'])
        ->and($rows[0]->causer_type)->toBe((new User)->getMorphClass())
        ->and($rows[0]->causer_id)->toBe($user->id)
        ->and($rows[0]->subject_type)->toBeNull()
        ->and($rows[0]->subject_id)->toBeNull()
        ->and(CarbonImmutable::parse((string) $rows[0]->created_at)->utc()->format('Y-m-d H:i:s'))->toBe('2024-02-01 03:00:00')
        ->and($rows[1]->description)->toBe('Aktivitas SIMPAS v1 (DELETE)')
        ->and(json_decode($rows[1]->properties, true)['path'])->toBe('/x/1');
    $count = json_decode($context->report->toJson(), true)['counts'][0];
    expect($count['source_table'])->toBe('user_activity_logs')
        ->and($count['target_table'])->toBe('activity_log')
        ->and($count['source_rows'])->toBe(2)
        ->and($count['target_rows'])->toBe(2);
});

it('summarises page views instead of moving them', function () {
    migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'GET');
    migrateActivityLogsRow(2, 'GET');
    migrateActivityLogsRow(3, 'HEAD');

    $context = migrateActivityLogsRun();

    $found = $context->report->findingsOf(FindingCode::NotMigrated);
    expect(DB::table('activity_log')->count())->toBe(0)
        ->and($found)->toHaveCount(1)
        ->and($found[0]->sourceTable)->toBe('user_activity_logs')
        ->and($found[0]->sourceId)->toBeNull()
        ->and($found[0]->detail)->toBe('3 baris GET/HEAD (keputusan builder MIG-5 butir 1)');
});

it('never reads request bodies', function () {
    migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'POST', ['request_payload' => 'PENANDA-RAHASIA', 'response_body' => 'PENANDA-BALASAN']);

    migrateActivityLogsRun();

    expect(json_encode(DB::table('activity_log')->get()))->not->toContain('PENANDA')
        ->and(DB::table('legacy_records')->where('source_table', 'user_activity_logs')->count())->toBe(0);
});

it('offers one audit action per method', function () {
    migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'POST');
    migrateActivityLogsRow(2, 'POST');
    migrateActivityLogsRow(3, 'PUT');
    migrateActivityLogsRow(4, 'GET');
    migrateActivityLogsRun();
    Permission::findOrCreate(AuditScope::READ_ALL_PERMISSION, 'web');
    $operator = User::factory()->create();
    $operator->givePermissionTo(AuditScope::READ_ALL_PERMISSION);

    $options = array_column(AuditLogList::run($operator, new AuditFilters(range: 'all'))['actionOptions'], 'value');

    $v1 = array_values(array_filter($options, static fn (string $v): bool => str_starts_with($v, 'Aktivitas SIMPAS v1')));
    expect($options)->toContain('Aktivitas SIMPAS v1 (POST)')
        ->and($v1)->toHaveCount(2);
});

it('reports rows of unmigrated users', function () {
    migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'POST');
    migrateActivityLogsRow(2, 'POST', ['user_id' => 99]);
    migrateActivityLogsRow(3, 'POST', ['user_id' => null]);

    $context = migrateActivityLogsRun();

    expect(DB::table('activity_log')->count())->toBe(1)
        ->and(ids($context->report, FindingCode::OrphanReference))->toBe([2, 3]);
});

it('counts other methods with the page views', function () {
    migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'GET');
    migrateActivityLogsRow(2, 'OPTIONS');

    $context = migrateActivityLogsRun();

    expect($context->report->findingsOf(FindingCode::NotMigrated)[0]->detail)
        ->toBe('2 baris GET/HEAD dan method lain (keputusan builder MIG-5 butir 1)');
});

it('inserts in batches across the whole table', function () {
    migrateActivityLogsFixture();
    foreach (range(1, 1203) as $id) {
        migrateActivityLogsRow($id, 'PATCH');
    }

    migrateActivityLogsRun();

    expect(DB::table('activity_log')->count())->toBe(1203);
});

it('honours skip rules', function () {
    migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'POST');
    migrateActivityLogsRow(2, 'POST');
    $rules = RuleBook::fromArray(['skip' => ['user_activity_logs' => [2 => 'uji']], 'fix' => []]);

    $context = migrateActivityLogsRun($rules);

    expect(DB::table('activity_log')->count())->toBe(1)
        ->and(ids($context->report, FindingCode::SkippedByRule))->toBe([2]);
});

it('[B36] pairs the moved rows and records the whole table, page views included, for table coverage', function () {
    migrateActivityLogsFixture();
    migrateActivityLogsRow(1, 'POST');
    migrateActivityLogsRow(2, 'GET');
    migrateActivityLogsRow(3, 'HEAD');
    migrateActivityLogsRow(4, 'PUT');

    $context = migrateActivityLogsRun();

    $json = json_decode($context->report->toJson(), true);
    expect([$json['counts'][0]['source_rows'], $json['counts'][0]['target_rows']])->toBe([2, 2])
        ->and($json['source_rows'])->toBe([['source_table' => 'user_activity_logs', 'rows' => 4]])
        ->and($context->report->findingsOf(FindingCode::NotMigrated)[0]->detail)->toBe('2 baris GET/HEAD (keputusan builder MIG-5 butir 1)');
});
