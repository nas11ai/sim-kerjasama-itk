<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateTargetOutputs;
use App\Models\FormSubmission;
use Illuminate\Support\Facades\DB;

function targetOutputFixture(): FormSubmission
{
    legacyFixture('submissions', 'submission_outers', 'submission_outer_types');
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 1]]);
    legacyInsert('submission_outer_types', [
        ['id' => 1, 'nama' => 'Publikasi Ilmiah'], ['id' => 2, 'nama' => 'Pertemuan Ilmiah'], ['id' => 3, 'nama' => 'HAKI'],
        ['id' => 4, 'nama' => ' Prototype '], ['id' => 5, 'nama' => 'Artikel LPPM'], ['id' => 6, 'nama' => 'Buku'],
        ['id' => 7, 'nama' => 'PKS'], ['id' => 8, 'nama' => 'Lain-lain'],
    ]);
    $submission = FormSubmission::factory()->create();
    app(IdMap::class)->record('submissions', 10, 'form_submissions', $submission->id);

    return $submission;
}

function targetOutputRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateTargetOutputs)->run($context);

    return $context;
}

it('maps every v1 output type name to its code and keeps the v1 name as description', function () {
    targetOutputFixture();
    $rows = [];
    foreach (range(1, 7) as $type) {
        $rows[] = ['id' => $type, 'submission_id' => 10, 'submission_outer_type_id' => $type, 'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00'];
    }
    legacyInsert('submission_outers', $rows);

    targetOutputRun();

    $out = DB::table('submission_target_outputs')->orderBy('id')->get();
    expect($out->pluck('output_type')->all())->toBe(['article', 'meeting', 'ip', 'prototype', 'article', 'book', 'pks'])
        ->and($out->pluck('description')->all())->toBe(['Publikasi Ilmiah', 'Pertemuan Ilmiah', 'HAKI', 'Prototype', 'Artikel LPPM', 'Buku', 'PKS']);
});

it('reports unknown type names and unmigrated submissions and skips them', function () {
    targetOutputFixture();
    legacyInsert('submission_outers', [
        ['id' => 1, 'submission_id' => 10, 'submission_outer_type_id' => 8], ['id' => 2, 'submission_id' => 11, 'submission_outer_type_id' => 1],
        ['id' => 3, 'submission_id' => 10, 'submission_outer_type_id' => 99], ['id' => 4, 'submission_id' => 10, 'submission_outer_type_id' => 6],
    ]);

    $context = targetOutputRun();

    expect(ids($context->report, FindingCode::InvalidValue))->toBe([1, 3])
        ->and(ids($context->report, FindingCode::OrphanReference))->toBe([2])
        ->and(DB::table('submission_target_outputs')->count())->toBe(1);
});

it('archives its tables once and counts rows', function () {
    targetOutputFixture();
    legacyInsert('submission_outers', [['id' => 1, 'submission_id' => 10, 'submission_outer_type_id' => 1]]);

    $context = targetOutputRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('submission_outers'), $count('submission_outer_types')])->toBe([1, 8])
        ->and($context->report->toJson())->toContain('"target-luaran"')->toContain('"submission_target_outputs"');
});
