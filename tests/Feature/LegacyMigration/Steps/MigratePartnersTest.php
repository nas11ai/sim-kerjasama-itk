<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigratePartners;
use App\Models\FormSubmission;
use Illuminate\Support\Facades\DB;

function partnerFixture(): FormSubmission
{
    legacyFixture('submissions', 'submission_partners');
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 1]]);
    $submission = FormSubmission::factory()->create();
    app(IdMap::class)->record('submissions', 10, 'form_submissions', $submission->id);

    return $submission;
}

/** @param  array<string, scalar|null>  $overrides */
function partnerRow(int $id, array $overrides = []): array
{
    return array_merge(['id' => $id, 'submission_id' => 10, 'nama_mitra' => "  Mitra {$id} ", 'cp_mitra' => 'CP', 'jabatan_mitra' => 'Direktur',
        'alamat_mitra' => 'Jl. A', 'telp_mitra' => '0811', 'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00'], $overrides);
}

function partnerRun(): MigrationContext
{
    $context = legacyContext();
    (new MigratePartners)->run($context);

    return $context;
}

it('writes only the filled lines into the partner description', function () {
    partnerFixture();
    legacyInsert('submission_partners', [partnerRow(1), partnerRow(2, ['jabatan_mitra' => ' ', 'alamat_mitra' => null, 'cp_mitra' => null])]);

    partnerRun();

    $rows = DB::table('submission_partners')->orderBy('institution_name')->get();
    expect($rows->pluck('institution_name')->all())->toBe(['Mitra 1', 'Mitra 2'])
        ->and($rows[0]->description)->toBe("Jabatan: Direktur\nAlamat: Jl. A\nTelepon: 0811")
        ->and($rows[0]->contact_person)->toBe('CP')
        ->and($rows[1]->description)->toBe('Telepon: 0811')
        ->and($rows[1]->contact_person)->toBeNull();
});

it('reports partners without a name and skips them', function () {
    partnerFixture();
    legacyInsert('submission_partners', [partnerRow(1, ['nama_mitra' => '  ']), partnerRow(2, ['nama_mitra' => null]), partnerRow(3)]);

    $context = partnerRun();

    expect(ids($context->report, FindingCode::InvalidValue))->toBe([1, 2])
        ->and(DB::table('submission_partners')->count())->toBe(1);
});

it('reports partners of submissions that were not migrated', function () {
    partnerFixture();
    legacyInsert('submission_partners', [partnerRow(1, ['submission_id' => 11]), partnerRow(2)]);

    $context = partnerRun();

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([1])
        ->and(DB::table('submission_partners')->count())->toBe(1);
});

it('archives its source table once and counts rows', function () {
    partnerFixture();
    legacyInsert('submission_partners', [partnerRow(1), partnerRow(2, ['nama_mitra' => ''])]);

    $context = partnerRun();

    expect(DB::table('legacy_records')->where('source_table', 'submission_partners')->count())->toBe(2)
        ->and($context->report->toJson())->toContain('"mitra"')->toContain('"submission_partners"');
});

it('cuts a long institution name and contact person by character and reports the column', function () {
    partnerFixture();
    legacyInsert('submission_partners', [partnerRow(1, ['nama_mitra' => str_repeat('é', 200), 'cp_mitra' => str_repeat('ü', 255)])]);

    $context = partnerRun();

    $partner = DB::table('submission_partners')->sole();
    $details = array_map(static fn ($finding): string => $finding->detail, $context->report->findingsOf(FindingCode::InvalidValue));
    expect($partner->institution_name)->toBe(str_repeat('é', 191))
        ->and($partner->contact_person)->toBe(str_repeat('ü', 191))
        ->and($details)->toBe(['institution_name dipotong ke 191 karakter', 'contact_person dipotong ke 191 karakter']);
});
