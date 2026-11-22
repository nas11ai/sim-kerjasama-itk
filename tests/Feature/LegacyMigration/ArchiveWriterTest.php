<?php

use App\LegacyMigration\ArchiveWriter;
use App\LegacyMigration\LegacyRow;
use Illuminate\Support\Facades\DB;

it('archives raw rows without the dropped columns', function () {
    $rows = [LegacyRow::of('user_activity_logs', (object) [
        'id' => 1, 'user_id' => 2, 'url' => '/x', 'request_payload' => '{"password":"p"}', 'response_body' => 'b', 'note' => null,
    ])];

    expect(app(ArchiveWriter::class)->archive('user_activity_logs', $rows, ['request_payload', 'response_body']))->toBe(1);

    $payload = json_decode((string) DB::table('legacy_records')->value('payload'), true);
    // jsonb tidak menjaga urutan kunci, jadi toEqual.
    expect($payload)->toEqual(['id' => 1, 'user_id' => 2, 'url' => '/x', 'note' => null]);
});
