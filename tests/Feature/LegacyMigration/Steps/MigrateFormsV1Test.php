<?php

use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\FormsV1\SubmissionFormV1;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\Models\FormField;
use App\Models\FormSubmission;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

function formV1Run(): object
{
    $context = legacyContext();
    (new MigrateFormsV1)->run($context);

    return $context;
}

/** @return list<array<string, mixed>> */
function formV1Steps(int $phaseId): array
{
    return DB::table('form_phase_details')->where('form_phase_id', $phaseId)->orderBy('order')
        ->get(['order', 'needs_review', 'deadline_type', 'deadline_cycle'])
        ->map(static fn (object $row): array => (array) $row)->all();
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    legacyFixture('submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files');
    legacyInsert('submission_types', [['id' => 1, 'nama' => ' Penelitian '], ['id' => 2, 'nama' => 'Baru']]);
    legacyInsert('submissions', [
        ['id' => 10, 'submission_type_id' => 1, 'created_at' => '2019-03-05 17:30:00'],
        ['id' => 11, 'submission_type_id' => 1, 'created_at' => '2024-01-01 00:00:00'],
    ]);
    legacyInsert('monevs', [['id' => 1, 'nama' => 'Monev70'], ['id' => 2, 'nama' => 'Monev 100']]);
    legacyInsert('submission_monevs', [['id' => 1, 'submission_id' => 10, 'monev_id' => 1], ['id' => 2, 'submission_id' => 10, 'monev_id' => 2]]);
    legacyInsert('file_type_formats', [['id' => 1, 'nama' => 'pdf'], ['id' => 2, 'nama' => 'URL']]);
    legacyInsert('file_types', [
        ['id' => 1, 'file_type_format_id' => 1, 'nama' => 'Laporan 70%'],
        ['id' => 2, 'file_type_format_id' => 1, 'nama' => ' Laporan 100% '],
        ['id' => 3, 'file_type_format_id' => 2, 'nama' => 'Tautan Video'],
        ['id' => 4, 'file_type_format_id' => 1, 'nama' => 'Berita Acara'],
    ]);
    legacyInsert('submission_additional_files', [
        ['id' => 1, 'submission_id' => 10, 'file_type_id' => 1], ['id' => 2, 'submission_id' => 10, 'file_type_id' => 2],
        ['id' => 3, 'submission_id' => 10, 'file_type_id' => 3], ['id' => 4, 'submission_id' => 10, 'file_type_id' => 4],
    ]);
});

it('builds a published phase per v1 submission type', function () {
    $context = formV1Run();

    $phase = $context->ids->require('submission_types', 1, 'form_phases');
    $form = $context->ids->require('submission_types', 1, 'forms');
    expect(DB::table('forms')->where('id', $form)->where('is_active', true)->whereNotNull('published_at')->where('title', 'Pengajuan Penelitian (v1)')->exists())->toBeTrue()
        ->and(DB::table('form_phases')->where('id', $phase)->where('is_active', true)->where('title', 'Tahap Penelitian (v1)')->exists())->toBeTrue()
        ->and(DB::table('form_phase_versions')->where('form_phase_id', $phase)->pluck('number')->all())->toBe([1])
        ->and(DB::table('form_phase_versions')->where('form_phase_id', $phase)->value('published_by'))->toBeNull()
        ->and(formV1Steps($phase))->toBe([
            ['order' => 1, 'needs_review' => true, 'deadline_type' => 'submit', 'deadline_cycle' => null],
            ['order' => 2, 'needs_review' => true, 'deadline_type' => 'submit', 'deadline_cycle' => 1],
            ['order' => 3, 'needs_review' => true, 'deadline_type' => 'submit', 'deadline_cycle' => 2],
            ['order' => 4, 'needs_review' => false, 'deadline_type' => 'output', 'deadline_cycle' => null],
        ])
        ->and(formV1Steps($context->ids->require('submission_types', 2, 'form_phases')))->toHaveCount(2)
        ->and(DB::table('form_fields')->where('form_id', $form)->orderBy('order')->pluck('label')->all())
        ->toBe(array_column(SubmissionFormV1::FIELDS, 'label'))
        ->and(DB::table('forms')->where('title', 'Laporan Monev II Penelitian (v1)')->exists())->toBeTrue()
        ->and($context->report->toJson())->toContain('"form_phases"');
});

it('anchors every v1 form at the oldest v1 submission', function () {
    formV1Run();

    $anchor = '2019-03-05 17:30:00';
    $localAnchor = date_create_immutable($anchor, new DateTimeZone('UTC'))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    expect(DB::table('forms')->pluck('created_at')->unique()->all())->toBe([$localAnchor])
        ->and(DB::table('forms')->pluck('published_at')->unique()->all())->toBe([$localAnchor])
        ->and(DB::table('form_fields')->pluck('created_at')->unique()->all())->toBe([$localAnchor])
        ->and(DB::table('form_fields')->where('is_required', true)->pluck('required_since')->unique()->all())->toBe([$localAnchor]);
});

it('[BR-FE-11] keeps the title required for the oldest v1 submission', function () {
    $context = formV1Run();
    $fieldId = FormV1Structure::forType(1)->fieldIds['judul'];
    $oldest = new FormSubmission;
    $oldest->created_at = DB::table('forms')->where('id', $context->ids->require('submission_types', 1, 'forms'))->value('created_at');

    expect(FormField::findOrFail($fieldId)->isRequiredFor($oldest))->toBeTrue();
});

it('puts URL file types in url fields and the rest in file fields', function () {
    formV1Run();

    $types = DB::table('form_fields')->join('field_types', 'field_types.id', '=', 'form_fields.field_type_id')
        ->whereIn('form_fields.label', ['Laporan 70%', 'Laporan 100%', 'Tautan Video', 'Berita Acara'])
        ->pluck('field_types.name', 'form_fields.label')->all();

    expect($types)->toEqualCanonicalizing(['Laporan 70%' => 'file', 'Laporan 100%' => 'file', 'Tautan Video' => 'url', 'Berita Acara' => 'file']);
});

it('grants every v1 form to the institution for submissions.create', function () {
    formV1Run();

    $institution = (int) DB::table('organizations')->where('type', 'institution')->value('id');
    expect(DB::table('form_access_controls')->count())->toBe(DB::table('forms')->count())
        ->and(DB::table('form_access_controls')->pluck('organization_id')->unique()->map(static fn ($id): int => (int) $id)->all())->toBe([$institution])
        ->and(DB::table('form_access_controls')->pluck('permission')->unique()->all())->toBe(['submissions.create']);
});

it('shares one output form across phases', function () {
    formV1Run();

    $form = DB::table('forms')->where('title', 'Unggah Luaran (v1)')->sole();
    $fields = DB::table('form_fields')->where('form_id', $form->id)->get();
    expect($fields)->toHaveCount(1)
        ->and($fields->first()->label)->toBe('Keterangan Luaran')
        ->and($fields->first()->is_required)->toBeFalse()
        ->and(DB::table('form_phase_details')->where('deadline_type', 'output')->distinct()->count('form_access_control_id'))->toBe(1);
});

it('resolves the structure back for later steps', function () {
    formV1Run();

    $structure = FormV1Structure::forType(1);
    $steps = formV1Steps($structure->phaseId);

    expect($structure->monev)->toHaveKeys([1, 2])
        ->and(DB::table('form_fields')->where('id', $structure->monev[2]['fields'][2])->value('label'))->toBe('Laporan 100%')
        ->and(array_keys($structure->monev[2]['fields']))->toBe([2, 3, 4])
        ->and($structure->monev[1]['fields'])->toHaveCount(1)
        ->and(array_keys($structure->fieldIds))->toBe(array_keys(SubmissionFormV1::FIELDS))
        ->and(count($steps))->toBe(4)
        ->and(DB::table('form_phase_details')->where('id', $structure->submitStepId)->value('order'))->toBe(1)
        ->and(DB::table('form_phase_details')->where('id', $structure->outputStepId)->value('deadline_type'))->toBe('output')
        ->and(DB::table('form_phase_versions')->where('id', $structure->versionId)->value('number'))->toBe(1)
        ->and(array_column($structure->labels, 'label'))->not->toContain('Skema')->toContain('Judul')
        ->and($structure->labels[0]['options'])->toBe([]);
});

it('resolves monev fields of repeated file type names back to their own field', function () {
    legacyInsert('file_types', [['id' => 5, 'file_type_format_id' => 1, 'nama' => 'Berita Acara ']]);
    legacyInsert('submission_additional_files', [['id' => 5, 'submission_id' => 10, 'file_type_id' => 5]]);

    $context = formV1Run();

    $fields = FormV1Structure::forType(1)->monev[2]['fields'];
    $labels = DB::table('form_fields')->whereIn('id', [$fields[4], $fields[5]])->orderBy('id')->pluck('label')->all();
    expect($fields)->toHaveKeys([4, 5])
        ->and($fields[4])->not->toBe($fields[5])
        ->and($labels)->toBe(['Berita Acara (v1 #4)', 'Berita Acara (v1 #5)'])
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([4, 5]);
});

it('snapshots monev form labels', function () {
    formV1Run();

    $monev = FormV1Structure::forType(1)->monev[2];
    $ids = DB::table('form_fields')->where('form_id', $monev['form'])->orderBy('order')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    expect($monev['labels'])->toBe([
        ['form_field_id' => $ids[0], 'type' => 'file', 'label' => 'Laporan 100%', 'options' => []],
        ['form_field_id' => $ids[1], 'type' => 'url', 'label' => 'Tautan Video', 'options' => []],
        ['form_field_id' => $ids[2], 'type' => 'file', 'label' => 'Berita Acara', 'options' => []],
    ]);
});

it('[B31-d] applies the rule book to the anchor', function () {
    $rules = RuleBook::fromArray(['skip' => ['submissions' => [10 => 'uji']], 'fix' => []]);
    $context = legacyContext(rules: $rules);
    (new MigrateFormsV1)->run($context);

    $local = date_create_immutable('2024-01-01 00:00:00', new DateTimeZone('UTC'))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    expect(DB::table('forms')->pluck('created_at')->unique()->all())->toBe([$local]);
});

it('archives file types, formats and monevs but not submission types', function () {
    formV1Run();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('file_types'), $count('file_type_formats'), $count('monevs'), $count('submission_types')])->toBe([4, 2, 2, 0]);
});

it('anchors at the step start when no v1 submission exists', function () {
    DB::connection('legacy')->table('submissions')->delete();
    $before = now()->startOfSecond();
    formV1Run();

    expect(DB::table('forms')->min('created_at'))->not->toBeNull()
        ->and(date_create((string) DB::table('forms')->min('created_at'))->getTimestamp())->toBeGreaterThanOrEqual($before->getTimestamp());
});

it('stops naming the missing reference type when the seeder has not run', function () {
    DB::table('form_types')->delete();

    expect(fn () => formV1Run())->toThrow(MissingReferenceData::class, "form_types: 'Monitoring Evaluasi Pengajuan' belum ada");
});
