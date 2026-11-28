<?php

use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\ArchiveWriter;
use App\LegacyMigration\LegacyRow;
use Illuminate\Support\Facades\DB;

it('archives raw rows without the dropped columns', function () {
    $rows = [LegacyRow::of('user_activity_logs', (object) [
        'id' => 1, 'user_id' => 2, 'url' => '/x', 'request_payload' => '{"password":"p"}', 'response_body' => 'b', 'note' => null,
    ])];

    expect((new ArchiveWriter(new MigrationReport))->archive('user_activity_logs', $rows, ['request_payload', 'response_body']))->toBe(1);

    $payload = json_decode((string) DB::table('legacy_records')->value('payload'), true);
    // jsonb tidak menjaga urutan kunci, jadi toEqual.
    expect($payload)->toEqual(['id' => 1, 'user_id' => 2, 'url' => '/x', 'note' => null]);
});

it('strips NUL bytes and reports the column without its value', function () {
    $report = new MigrationReport;

    (new ArchiveWriter($report))->archive('posts', [LegacyRow::of('posts', (object) ['id' => 3, 'isi' => "a\0b"])]);

    expect(DB::table('legacy_records')->value('payload'))->toContain('"ab"')
        ->and(ids($report, FindingCode::InvalidValue))->toBe([3])
        ->and($report->findings()[0]->detail)->toBe('isi memuat byte NUL, dibuang dari arsip');
});

it('stores 501 rows across two batches', function () {
    $rows = array_map(static fn (int $i): LegacyRow => LegacyRow::of('t', (object) ['id' => $i]), range(1, 501));

    expect((new ArchiveWriter(new MigrationReport))->archive('t', $rows))->toBe(501)
        ->and(DB::table('legacy_records')->count())->toBe(501);
});
