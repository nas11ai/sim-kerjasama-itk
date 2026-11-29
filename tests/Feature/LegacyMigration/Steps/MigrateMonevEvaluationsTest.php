<?php

use App\Actions\Review\StartEvaluationForm;
use App\LegacyMigration\Evaluations\MonevForms;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigrateMonevEvaluations;
use App\Models\FormSubmission;
use App\Models\Reviewer;
use App\Models\ReviewEvaluationForm;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

function monevEvalRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateFormsV1)->run($context);
    (new MigrateMonevEvaluations)->run($context);

    return $context;
}

/** @return list<object> */
function monevEvalFields(int $versionId): array
{
    return DB::table('review_form_fields')->join('field_types', 'field_types.id', '=', 'review_form_fields.field_type_id')
        ->where('review_evaluation_form_version_id', $versionId)->orderBy('order')
        ->get(['review_form_fields.*', 'field_types.name as type'])->all();
}

function monevEvalFormOf(MigrationContext $context, int $questionnaireId): int
{
    $version = $context->ids->require('questionnaire_forms', $questionnaireId, 'review_evaluation_form_versions');

    return (int) DB::table('review_evaluation_form_versions')->where('id', $version)->value('review_evaluation_form_id');
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture(
        'submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files',
        'questionnaire_forms', 'questions', 'question_types', 'choices',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian'], ['id' => 2, 'nama' => 'Pengabdian']]);
    legacyInsert('submissions', [
        ['id' => 10, 'submission_type_id' => 1, 'created_at' => '2019-03-05 17:30:00'], ['id' => 20, 'submission_type_id' => 2, 'created_at' => '2024-01-01 00:00:00'],
    ]);
    legacyInsert('monevs', [
        ['id' => 6, 'nama' => 'monev 70 2024', 'is_active' => 0], ['id' => 9, 'nama' => 'Monev70PengmasBatch12025', 'is_active' => 1],
        ['id' => 10, 'nama' => 'Monev 70 Penelitian 2025', 'is_active' => 1], ['id' => 12, 'nama' => 'Monev 100 Penelitian 2025', 'is_active' => 1],
        ['id' => 16, 'nama' => 'Monev70Pengmas2026', 'is_active' => 1],
    ]);
    legacyInsert('submission_monevs', [
        ['id' => 1, 'submission_id' => 10, 'monev_id' => 10], ['id' => 2, 'submission_id' => 10, 'monev_id' => 12], ['id' => 3, 'submission_id' => 20, 'monev_id' => 9],
    ]);
    legacyInsert('question_types', [['id' => 1, 'nama' => 'Text'], ['id' => 2, 'nama' => 'Radio'], ['id' => 3, 'nama' => 'Checkbox'], ['id' => 4, 'nama' => 'Skala']]);
    legacyInsert('questionnaire_forms', [
        ['id' => 18, 'submission_type_id' => 1, 'monev_id' => 10, 'version' => 1, 'created_at' => '2025-09-09 12:35:06'],
        ['id' => 19, 'submission_type_id' => 1, 'monev_id' => 10, 'version' => 2, 'parent_id' => 18, 'created_at' => '2025-09-13 17:25:35'],
        ['id' => 29, 'submission_type_id' => 1, 'monev_id' => 12, 'version' => 1, 'created_at' => '2025-12-04 11:27:18'],
        ['id' => 9, 'submission_type_id' => 2, 'monev_id' => 6, 'version' => 1, 'created_at' => '2025-01-19 13:07:19'],
        ['id' => 17, 'submission_type_id' => 2, 'monev_id' => 9, 'version' => 1, 'created_at' => '2025-09-08 09:19:40'],
        ['id' => 37, 'submission_type_id' => 2, 'monev_id' => 16, 'version' => 1, 'created_at' => '2026-08-31 13:18:40'],
        ['id' => 51, 'submission_type_id' => 2, 'monev_id' => 12, 'version' => 1, 'created_at' => '2026-08-31 13:18:40'],
    ]);
    legacyInsert('questions', [
        ['id' => 1, 'questionnaire_form_id' => 18, 'question_type_id' => 1, 'pertanyaan' => ' Kesesuaian ', 'is_required' => 1],
        ['id' => 2, 'questionnaire_form_id' => 18, 'question_type_id' => 2, 'pertanyaan' => 'Kemajuan', 'is_required' => 1],
        ['id' => 3, 'questionnaire_form_id' => 18, 'question_type_id' => 3, 'pertanyaan' => 'Dokumen', 'is_required' => 0],
        ['id' => 4, 'questionnaire_form_id' => 18, 'question_type_id' => 2, 'pertanyaan' => 'Tanpa pilihan', 'is_required' => 0],
        ['id' => 5, 'questionnaire_form_id' => 18, 'question_type_id' => 4, 'pertanyaan' => 'Aneh', 'is_required' => 0],
        ['id' => 6, 'questionnaire_form_id' => 19, 'question_type_id' => 1, 'pertanyaan' => 'Kesesuaian', 'is_required' => 1],
        ['id' => 7, 'questionnaire_form_id' => 37, 'question_type_id' => 1, 'pertanyaan' => 'Capaian', 'is_required' => 1],
        ['id' => 8, 'questionnaire_form_id' => 9, 'question_type_id' => 1, 'pertanyaan' => 'Capaian', 'is_required' => 1],
        ['id' => 9, 'questionnaire_form_id' => 17, 'question_type_id' => 1, 'pertanyaan' => 'Capaian', 'is_required' => 1],
        ['id' => 10, 'questionnaire_form_id' => 29, 'question_type_id' => 1, 'pertanyaan' => 'Akhir', 'is_required' => 1],
    ]);
    legacyInsert('choices', [
        ['id' => 1, 'question_id' => 2, 'keterangan' => ' Sesuai '], ['id' => 2, 'question_id' => 2, 'keterangan' => 'Tidak sesuai'],
        ['id' => 3, 'question_id' => 3, 'keterangan' => 'Laporan kemajuan, final'], ['id' => 4, 'question_id' => 3, 'keterangan' => 'Log book'],
    ]);
});

it('builds one evaluation form per v1 monev and type with a version per questionnaire', function () {
    $context = monevEvalRun();

    $form = monevEvalFormOf($context, 18);
    $versions = DB::table('review_evaluation_form_versions')->where('review_evaluation_form_id', $form)->orderBy('number')->get();
    expect(DB::table('review_evaluation_forms')->where('id', $form)->value('title'))->toBe('Evaluasi Monev 70 Penelitian 2025 Penelitian (v1)')
        ->and($versions->pluck('number')->all())->toBe([1, 2])
        ->and($versions->pluck('id')->all())->toBe([
            $context->ids->require('questionnaire_forms', 18, 'review_evaluation_form_versions'),
            $context->ids->require('questionnaire_forms', 19, 'review_evaluation_form_versions'),
        ])
        ->and(monevEvalFormOf($context, 19))->toBe($form);
});

it('ends every version with the information-only monev result field', function () {
    $context = monevEvalRun();

    foreach ([18, 19, 37] as $questionnaire) {
        $fields = monevEvalFields($context->ids->require('questionnaire_forms', $questionnaire, 'review_evaluation_form_versions'));
        $last = end($fields);
        $options = DB::table('review_form_field_options')->where('review_form_field_id', $last->id)->orderBy('order')->pluck('label')->all();
        expect($last->label)->toBe('Hasil Monev (v1)')
            ->and($last->type)->toBe('radio')
            ->and($last->is_required)->toBeFalse()
            ->and($last->description)->toBe('Keputusan admin LPPM di SIMPAS v1. Tidak menghentikan siklus berikutnya.')
            ->and($options)->toBe(['Lolos', 'Tidak Lolos'])
            ->and($context->ids->require('questionnaire_forms', $questionnaire, 'review_form_fields'))->toBe($last->id);
    }
});

it('maps v1 question types to field types', function () {
    $context = monevEvalRun();

    $fields = monevEvalFields($context->ids->require('questionnaire_forms', 18, 'review_evaluation_form_versions'));
    $choices = DB::table('review_form_field_options')->where('review_form_field_id', $context->ids->require('questions', 2, 'review_form_fields'))->orderBy('order')->get();
    expect(array_map(static fn (object $f): array => [$f->label, $f->type, $f->is_required], $fields))->toBe([
        ['Kesesuaian', 'textarea', true], ['Kemajuan', 'radio', true], ['Dokumen', 'checkbox', false], ['Tanpa pilihan', 'textarea', false], ['Hasil Monev (v1)', 'radio', false],
    ])
        ->and($choices->pluck('label')->all())->toBe(['Sesuai', 'Tidak sesuai'])
        ->and($choices->pluck('value')->all())->toBe([null, null])
        ->and($context->ids->require('choices', 3, 'review_form_field_options'))->not->toBeNull()
        ->and(ids($context->report, FindingCode::DerivedValue))->toContain(4)
        ->and($context->ids->find('questions', 5, 'review_form_fields'))->toBeNull()
        ->and(ids($context->report, FindingCode::InvalidValue))->toContain(5);
});

it('reports choices of a text question instead of dropping them silently', function () {
    legacyInsert('choices', [['id' => 9, 'question_id' => 1, 'keterangan' => 'Pilihan lama']]);

    $context = monevEvalRun();

    $details = array_map(static fn ($finding): string => "{$finding->sourceTable}#{$finding->sourceId} {$finding->detail}", $context->report->findingsOf(FindingCode::InvalidValue));
    expect($details)->toContain('questions#1 pertanyaan teks punya 1 pilihan, pilihannya tidak dipindah')
        ->and($context->ids->find('choices', 9, 'review_form_field_options'))->toBeNull();
});

it('attaches every monev form to its cycle step and requires only the newest active one', function () {
    $context = monevEvalRun();

    $step = FormV1Structure::forType(2)->monev[1]['step'];
    $links = DB::table('step_evaluation_forms')->where('form_phase_detail_id', $step)->orderBy('order')->get();
    expect($links->pluck('review_evaluation_form_id')->all())->toBe([monevEvalFormOf($context, 9), monevEvalFormOf($context, 17), monevEvalFormOf($context, 37)])
        ->and($links->pluck('order')->all())->toBe([1, 2, 3])
        ->and($links->pluck('is_required')->all())->toBe([false, false, true])
        ->and($links->pluck('is_active')->all())->toBe([false, true, true])
        ->and(DB::table('step_evaluation_forms')->where('form_phase_detail_id', FormV1Structure::forType(1)->monev[2]['step'])->pluck('review_evaluation_form_id')->all())
        ->toBe([monevEvalFormOf($context, 29)]);
});

it('gives a reviewer assigned to a v1 monev cycle exactly one required sheet', function () {
    $context = monevEvalRun();
    $structure = FormV1Structure::forType(2);
    $parent = FormSubmission::factory()->create(['form_id' => $structure->formId, 'form_phase_detail_id' => $structure->submitStepId]);
    $report = FormSubmission::factory()->create([
        'form_id' => $structure->monev[1]['form'], 'form_phase_detail_id' => $structure->monev[1]['step'], 'parent_submission_id' => $parent->id,
    ]);
    $reviewer = Reviewer::factory()->create();
    DB::table('submission_reviewers')->insert(['form_submission_id' => $report->id, 'reviewer_id' => $reviewer->id, 'evaluation_status' => 'pending', 'status' => 'active']);

    $offered = DB::table('step_evaluation_forms')->where('form_phase_detail_id', $structure->monev[1]['step'])->where('is_active', true)->pluck('review_evaluation_form_id');
    foreach ($offered as $formId) {
        StartEvaluationForm::run($report, ReviewEvaluationForm::findOrFail($formId), $reviewer->user);
    }

    expect(DB::table('reviewer_form_assignments')->where('is_required', true)->pluck('review_evaluation_form_id')->all())->toBe([monevEvalFormOf($context, 37)])
        ->and(DB::table('reviewer_form_assignments')->count())->toBe(2);
});

it('reports a questionnaire whose monev has no cycle in its type', function () {
    $context = monevEvalRun();

    expect($context->ids->find('questionnaire_forms', 51, 'review_evaluation_form_versions'))->toBeNull()
        ->and(ids($context->report, FindingCode::InvalidValue))->toContain(51);
});

it('resolves versions back for later steps', function () {
    $context = monevEvalRun();

    $forms = MonevForms::load($context);
    expect($forms->version(19)['number'] ?? null)->toBe(2)
        ->and($forms->version(19)['hasil'] ?? null)->toBe($context->ids->require('questionnaire_forms', 19, 'review_form_fields'))
        ->and($forms->latest(1, 10))->toBe($forms->version(19))
        ->and($forms->form(1, 10))->toBe(monevEvalFormOf($context, 18))
        ->and($forms->form(2, 12))->toBeNull()
        ->and($forms->version(51))->toBeNull();
});

it('archives the questionnaire tables and counts rows', function () {
    $context = monevEvalRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('questionnaire_forms'), $count('questions'), $count('question_types'), $count('choices'), $count('monevs')])->toBe([7, 10, 4, 4, 5])
        ->and($context->report->toJson())->toContain('"evaluasi-monev-v1"')->toContain('"review_evaluation_form_versions"');
});
