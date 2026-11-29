<?php

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\ReportStore;
use Illuminate\Support\Facades\Storage;

function sampleReport(): MigrationReport
{
    $report = new MigrationReport;
    $report->add(new Finding('profil', FindingCode::UserWithoutRole, 'users', 31, 'role_id kosong'));

    return $report;
}

it('writes markdown and json under legacy-migration on the local disk by default', function () {
    Storage::fake('local');

    $paths = app(ReportStore::class)->write(sampleReport(), 'migrate');

    expect($paths)->toHaveCount(2)
        ->and($paths[0])->toMatch('#legacy-migration/migrate-\d{8}-\d{6}\.md$#')
        ->and($paths[1])->toMatch('#legacy-migration/migrate-\d{8}-\d{6}\.json$#');
    Storage::disk('local')->assertExists('legacy-migration/'.basename($paths[0]));
    expect(Storage::disk('local')->get('legacy-migration/'.basename($paths[0])))->toContain('users#31: role_id kosong');
});

it('writes to the --report base path with .md and .json appended', function () {
    $base = sys_get_temp_dir().'/legacy-report-'.uniqid();

    $paths = app(ReportStore::class)->write(sampleReport(), 'migrate', $base);

    expect($paths)->toBe([$base.'.md', $base.'.json'])
        ->and(file_exists($base.'.md'))->toBeTrue()
        ->and(json_decode((string) file_get_contents($base.'.json'), true)['findings'][0]['code'])->toBe('user_without_role');
    unlink($base.'.md');
    unlink($base.'.json');
});
