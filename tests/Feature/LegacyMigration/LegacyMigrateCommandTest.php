<?php

use App\LegacyMigration\IdMap;
use Illuminate\Support\Facades\Storage;

it('succeeds on an empty target and writes the report', function () {
    Storage::fake('local');

    $this->artisan('legacy:migrate')->assertExitCode(0);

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
