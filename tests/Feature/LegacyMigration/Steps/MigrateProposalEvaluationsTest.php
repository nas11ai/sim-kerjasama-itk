<?php

use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigrateProposalEvaluations;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

function propEvalRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateFormsV1)->run($context);
    (new MigrateProposalEvaluations)->run($context);

    return $context;
}

/** @return list<array<string, mixed>> */
function propEvalOptions(int $fieldId): array
{
    return DB::table('review_form_field_options')->where('review_form_field_id', $fieldId)->orderBy('order')
        ->get(['label', 'value', 'order', 'deleted_at'])->map(static fn (object $row): array => (array) $row)->all();
}

function propEvalField(MigrationContext $context, int $indicatorId): object
{
    return DB::table('review_form_fields')->where('id', $context->ids->require('evaluation_indicators', $indicatorId, 'review_form_fields'))->sole();
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture(
        'submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files', 'schemes',
        'evaluation_components', 'evaluation_component_statuses', 'evaluation_indicators', 'evaluation_indicator_statuses', 'scale_definitions', 'scale_definition_statuses',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => ' Penelitian '], ['id' => 3, 'nama' => 'BIMA'], ['id' => 5, 'nama' => 'Penelitian Kemitraan']]);
    legacyInsert('submissions', [['id' => 10, 'submission_type_id' => 1, 'created_at' => '2019-03-05 17:30:00']]);
    foreach (['evaluation_component_statuses', 'evaluation_indicator_statuses', 'scale_definition_statuses'] as $table) {
        legacyInsert($table, [['id' => 1, 'nama' => 'Aktif'], ['id' => 2, 'nama' => 'Tidak Aktif']]);
    }
    legacyInsert('schemes', [['id' => 53, 'submission_type_id' => 3, 'nama' => ' Skema A '], ['id' => 55, 'submission_type_id' => 3, 'nama' => 'Skema B']]);
    legacyInsert('evaluation_components', [
        ['id' => 2, 'submission_type_id' => 1, 'evaluation_component_status_id' => 2, 'nama' => 'Proposal Lama'],
        ['id' => 28, 'submission_type_id' => 1, 'evaluation_component_status_id' => 1, 'nama' => ' Proposal Baru '],
        ['id' => 40, 'submission_type_id' => 3, 'scheme_id' => 53, 'evaluation_component_status_id' => 1, 'nama' => 'Komponen A'],
        ['id' => 41, 'submission_type_id' => 3, 'scheme_id' => 55, 'evaluation_component_status_id' => 1, 'nama' => 'Komponen B'],
    ]);
    legacyInsert('evaluation_indicators', [
        ['id' => 2, 'evaluation_component_id' => 2, 'evaluation_indicator_status_id' => 2, 'nama' => 'Rumusan masalah'],
        ['id' => 28, 'evaluation_component_id' => 28, 'evaluation_indicator_status_id' => 1, 'nama' => ' Kebaruan '],
        ['id' => 29, 'evaluation_component_id' => 28, 'evaluation_indicator_status_id' => 2, 'nama' => 'Metode'],
        ['id' => 40, 'evaluation_component_id' => 40, 'evaluation_indicator_status_id' => 1, 'nama' => 'Luaran'],
        ['id' => 41, 'evaluation_component_id' => 41, 'evaluation_indicator_status_id' => 1, 'nama' => 'Luaran'],
    ]);
    legacyInsert('scale_definitions', [
        ['id' => 100, 'evaluation_indicator_id' => 28, 'scale_definition_status_id' => 1, 'nama_skala' => 'Excelent', 'nilai_skala' => '6', 'definisi' => ' Uraian terdiri dari tiga bagian '],
        ['id' => 101, 'evaluation_indicator_id' => 28, 'scale_definition_status_id' => 2, 'nama_skala' => 'Baik', 'nilai_skala' => '4', 'definisi' => 'Cukup jelas'],
        ['id' => 102, 'evaluation_indicator_id' => 28, 'scale_definition_status_id' => 1, 'nama_skala' => 'Kurang', 'nilai_skala' => '2', 'definisi' => 'Tidak jelas', 'deleted_at' => '2025-02-01 00:00:00'],
        ['id' => 110, 'evaluation_indicator_id' => 2, 'scale_definition_status_id' => 1, 'nama_skala' => 'Baik', 'nilai_skala' => '5', 'definisi' => 'A'],
        ['id' => 111, 'evaluation_indicator_id' => 2, 'scale_definition_status_id' => 1, 'nama_skala' => 'Cukup', 'nilai_skala' => '5', 'definisi' => 'B'],
        ['id' => 120, 'evaluation_indicator_id' => 29, 'scale_definition_status_id' => 1, 'nama_skala' => 'Ya', 'nilai_skala' => '1', 'definisi' => 'Ada'],
        ['id' => 130, 'evaluation_indicator_id' => 40, 'scale_definition_status_id' => 1, 'nama_skala' => 'Ya', 'nilai_skala' => '1', 'definisi' => 'Ada'],
        ['id' => 131, 'evaluation_indicator_id' => 41, 'scale_definition_status_id' => 1, 'nama_skala' => 'Ya', 'nilai_skala' => '1', 'definisi' => 'Ada'],
    ]);
});

it('versions a type by component generation', function () {
    $context = propEvalRun();

    $form = DB::table('review_evaluation_forms')->where('id', $context->ids->require('submission_types', 1, 'review_evaluation_forms'))->sole();
    $versions = DB::table('review_evaluation_form_versions')->where('review_evaluation_form_id', $form->id)->orderBy('number')->get();
    $anchor = DB::table('forms')->min('created_at');
    expect($form->title)->toBe('Evaluasi Proposal Penelitian (v1)')
        ->and($versions->pluck('number')->all())->toBe([1, 2])
        ->and($versions->pluck('published_at')->unique()->all())->toBe([$anchor])
        ->and($context->ids->require('evaluation_components', 2, 'review_evaluation_form_versions'))->toBe($versions[0]->id)
        ->and($context->ids->require('evaluation_components', 28, 'review_evaluation_form_versions'))->toBe($versions[1]->id)
        ->and(propEvalField($context, 2)->review_evaluation_form_version_id)->toBe($versions[0]->id)
        ->and(propEvalField($context, 28)->review_evaluation_form_version_id)->toBe($versions[1]->id);
});

it('attaches the form to the v1 submission step as required and active', function () {
    $context = propEvalRun();

    $link = DB::table('step_evaluation_forms')->where('review_evaluation_form_id', $context->ids->require('submission_types', 1, 'review_evaluation_forms'))->sole();
    expect($link->form_phase_detail_id)->toBe(FormV1Structure::forType(1)->submitStepId)
        ->and($link->is_required)->toBeTrue()
        ->and($link->is_active)->toBeTrue()
        ->and($link->order)->toBe(1);
});

it('writes one radio field per indicator with the scale options', function () {
    $context = propEvalRun();

    $field = propEvalField($context, 28);
    $type = DB::table('field_types')->where('id', $field->field_type_id)->value('name');
    $options = propEvalOptions($field->id);
    expect($type)->toBe('radio')
        ->and($field->label)->toBe('Kebaruan')
        ->and($field->description)->toBe('Proposal Baru: Kebaruan')
        ->and($field->is_required)->toBeTrue()
        ->and(propEvalField($context, 29)->is_required)->toBeFalse()
        ->and(propEvalField($context, 2)->is_required)->toBeFalse()
        ->and(array_column($options, 'label'))->toBe(['Kurang (2): Tidak jelas', 'Baik (4): Cukup jelas', 'Excelent (6): Uraian terdiri dari tiga bagian'])
        ->and(array_column($options, 'value'))->toBe(['2', '4', '6'])
        ->and(array_column($options, 'order'))->toBe([1, 2, 3])
        ->and($context->ids->require('scale_definitions', 100, 'review_form_field_options'))
        ->toBe(DB::table('review_form_field_options')->where('review_form_field_id', $field->id)->where('order', 3)->value('id'));
});

it('keeps retired scales readable but not offered', function () {
    $context = propEvalRun();

    $options = propEvalOptions(propEvalField($context, 28)->id);
    expect(array_map(static fn (array $o): bool => $o['deleted_at'] !== null, $options))->toBe([true, true, false]);
});

it('leaves option values empty when an indicator repeats a scale value', function () {
    $context = propEvalRun();

    $options = propEvalOptions(propEvalField($context, 2)->id);
    expect(array_column($options, 'value'))->toBe([null, null])
        ->and(array_column($options, 'label'))->toBe(['Baik (5): A', 'Cukup (5): B']);
});

it('fits long indicator names and keeps the full text in the description', function () {
    DB::connection('legacy')->table('evaluation_indicators')->where('id', 28)->update(['nama' => str_repeat('x', 686)]);

    $context = propEvalRun();

    $field = propEvalField($context, 28);
    expect($field->label)->toBe(str_repeat('x', 191))
        ->and($field->description)->toBe('Proposal Baru: '.str_repeat('x', 686))
        ->and(ids($context->report, FindingCode::InvalidValue))->toContain(28);
});

it('suffixes options that repeat once cut to the column', function () {
    DB::connection('legacy')->table('scale_definitions')->whereIn('id', [100, 101])->update(['nama_skala' => str_repeat('s', 200)]);

    $context = propEvalRun();

    $labels = array_column(propEvalOptions(propEvalField($context, 28)->id), 'label');
    expect($labels[1])->toBe(str_repeat('s', 181).' (v1 #101)')
        ->and($labels[2])->toBe(str_repeat('s', 181).' (v1 #100)');
});

it('puts per-scheme components in one optional version labelled by scheme', function () {
    $context = propEvalRun();

    $form = $context->ids->require('submission_types', 3, 'review_evaluation_forms');
    $versions = DB::table('review_evaluation_form_versions')->where('review_evaluation_form_id', $form)->pluck('id')->all();
    expect($versions)->toHaveCount(1)
        ->and(propEvalField($context, 40)->label)->toBe('Luaran (Skema A)')
        ->and(propEvalField($context, 41)->label)->toBe('Luaran (Skema B)')
        ->and(propEvalField($context, 40)->is_required)->toBeFalse()
        ->and(propEvalField($context, 41)->review_evaluation_form_version_id)->toBe($versions[0]);
});

it('reports an indicator without scales and skips it', function () {
    legacyInsert('evaluation_indicators', [['id' => 30, 'evaluation_component_id' => 28, 'evaluation_indicator_status_id' => 1, 'nama' => 'Kosong']]);

    $context = propEvalRun();

    expect($context->ids->find('evaluation_indicators', 30, 'review_form_fields'))->toBeNull()
        ->and(ids($context->report, FindingCode::InvalidValue))->toContain(30);
});

it('writes no form for a type without components', function () {
    $context = propEvalRun();

    expect($context->ids->find('submission_types', 5, 'review_evaluation_forms'))->toBeNull()
        ->and(DB::table('review_evaluation_forms')->count())->toBe(2);
});

it('archives the rubric tables and counts rows', function () {
    $context = propEvalRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    $json = $context->report->toJson();
    expect([$count('evaluation_components'), $count('evaluation_indicators'), $count('scale_definitions'), $count('scale_definition_statuses')])->toBe([4, 5, 8, 2])
        ->and($json)->toContain('"evaluasi-proposal-v1"')->toContain('"review_form_fields"')->toContain('"review_form_field_options"');
});
