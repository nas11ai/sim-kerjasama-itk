<?php

use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\PeriodDates;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigratePeriods;
use App\LegacyMigration\Steps\MigrateSubmissions;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\Scheme;
use App\Models\UserProfile;
use App\Queries\Submission\FieldLabelSnapshot;
use App\Queries\Submission\FirstSubmitAt;
use App\Queries\Submission\SubmissionYear;
use App\Support\RequiredFieldGuard;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * @param  array<string, scalar|null>  $overrides
 * @return array<string, scalar|null>
 */
function submRow(int $id, array $overrides = []): array
{
    return array_merge([
        'id' => $id, 'submission_period_id' => 16, 'scheme_id' => 1, 'submission_status_id' => 1, 'level_of_technology_readiness_id' => null,
        'research_focus_id' => null, 'submission_type_id' => 1, 'user_profile_id' => 5, 'judul_penelitian' => "  Judul {$id}  ",
        'is_submitted' => 1, 'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00',
    ], $overrides);
}

/** @return list<int> */
function submOrphans(MigrationContext $context): array
{
    $found = array_filter($context->report->findingsOf(FindingCode::OrphanReference), static fn ($finding): bool => $finding->step === MigrateSubmissions::NAME);

    return array_values(array_map(static fn ($finding): int => (int) $finding->sourceId, $found));
}

function submRun(?MigrationContext $context = null): MigrationContext
{
    $context ??= legacyContext();
    if (!DB::table('forms')->exists()) {
        (new MigrateFormsV1)->run($context);
        (new MigratePeriods(PeriodDates::of([])))->run($context);
    }
    (new MigrateSubmissions)->run($context);

    return $context;
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-11-28 02:00:00', 'UTC'));
    legacyFixture(
        'submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files',
        'submission_periods', 'submission_categories', 'submission_category_statuses', 'scheme_submission_categories', 'schemes',
        'submission_statuses', 'research_focuses', 'level_of_technology_readinesses', 'reviewer_submission_revisions', 'submission_evaluations',
    );
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'Penelitian'], ['id' => 2, 'nama' => 'Pengabdian']]);
    legacyInsert('submission_statuses', [
        ['id' => 1, 'nama' => 'Menunggu Persetujuan'], ['id' => 2, 'nama' => 'Disetujui'], ['id' => 3, 'nama' => 'Sedang Direvisi'], ['id' => 4, 'nama' => 'Ditolak'],
    ]);
    legacyInsert('research_focuses', [['id' => 3, 'nama' => 'Smart City']]);
    legacyInsert('level_of_technology_readinesses', [['id' => 2, 'nama' => 'Riset Dasar', 'tingkat' => '1-3']]);
    legacyInsert('submission_category_statuses', [['id' => 1, 'nama' => 'Aktif']]);
    legacyInsert('submission_categories', [['id' => 1, 'submission_category_status_id' => 1, 'nama' => 'Kategori A']]);
    legacyInsert('schemes', [['id' => 1, 'submission_type_id' => 1, 'nama' => 'Skema B']]);
    legacyInsert('scheme_submission_categories', [['id' => 1, 'scheme_id' => 1, 'submission_category_id' => 1]]);
    legacyInsert('submission_periods', [[
        'id' => 16, 'submission_category_id' => 1, 'period' => 'Lama', 'open_time' => '2024-01-05 08:00:00',
        'close_time' => '2024-03-01 00:00:00', 'last_progress_time' => '2024-06-30 17:00:00', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00',
    ]]);

    $this->scheme = Scheme::factory()->create();
    $this->profile = UserProfile::factory()->create();
    $this->ids = app(IdMap::class);
    $this->ids->record('schemes', 1, 'schemes', $this->scheme->id);
    $this->ids->record('user_profiles', 5, 'user_profiles', $this->profile->id);
});

it('writes the submission in its final v1 state on the v1 form', function () {
    legacyInsert('submissions', [submRow(10), submRow(11, ['is_submitted' => 0])]);

    $context = submRun();

    $form = FormV1Structure::forType(1);
    $sent = FormSubmission::query()->where('legacy_id', 10)->firstOrFail();
    $draft = FormSubmission::query()->where('legacy_id', 11)->firstOrFail();
    expect($sent->status?->key())->toBe('submitted')
        ->and($sent->is_submitted)->toBeTrue()
        ->and($sent->last_completed_step)->toBe(7)
        ->and($sent->title)->toBe('Judul 10')
        ->and($sent->form_id)->toBe($form->formId)
        ->and($sent->form_phase_detail_id)->toBe($form->submitStepId)
        ->and($sent->trl_id)->toBeNull()
        ->and($sent->scheme_id)->toBe($this->scheme->id)
        ->and($sent->submitted_by)->toBe($this->profile->user_id)
        ->and($sent->submission_period_id)->toBe($context->ids->require('submission_periods', 16, 'submission_periods'))
        ->and($sent->created_at?->format('Y-m-d H:i:s'))->toBe('2024-02-01 11:00:00')
        ->and($draft->status?->key())->toBe('draft')
        ->and($draft->last_completed_step)->toBe(6)
        ->and($context->ids->require('submissions', 10, 'form_submissions'))->toBe($sent->id);
});

it('stores answers by field and the scheme as its answer and in its column', function () {
    legacyInsert('submissions', [submRow(10, [
        'abstrak' => ' Abstrak ', 'kata_kunci_english' => 'kw', 'research_focus_id' => 3, 'level_of_technology_readiness_id' => 2,
        'total_dana' => '75000000.00', 'dana_pribadi' => '0', 'dana_lain' => '', 'nomor_telepon' => '0812',
    ])]);

    $context = submRun();

    $form = FormV1Structure::forType(1);
    $submission = FormSubmission::query()->where('legacy_id', 10)->firstOrFail();
    $answers = DB::table('form_field_responses')->where('form_submission_id', $submission->id)->pluck('value', 'form_field_id')->all();
    $byKey = [];
    foreach ($form->fieldIds as $key => $fieldId) {
        if (array_key_exists($fieldId, $answers)) {
            $byKey[$key] = $answers[$fieldId];
        }
    }
    ksort($byKey);
    expect($byKey)->toBe([
        'abstrak' => 'Abstrak', 'fokus' => 'Smart City', 'judul' => 'Judul 10', 'kata_kunci_en' => 'kw',
        'skema' => "{$this->scheme->id}", 'telepon' => '0812', 'tkt' => 'Riset Dasar (TKT 1-3)', 'total_dana' => '75000000',
    ])->and($submission->scheme_id)->toBe($this->scheme->id)
        ->and($context->report->findings())->toBe([]);
});

it('[BR-SM-02] answers the required scheme field so the proposer can resubmit', function () {
    legacyInsert('submissions', [submRow(10, ['submission_status_id' => 3])]);

    submRun();

    $submission = FormSubmission::query()->where('legacy_id', 10)->firstOrFail();
    $scheme = DB::table('form_field_responses')->where('form_submission_id', $submission->id)
        ->where('form_field_id', FormV1Structure::forType(1)->fieldIds['skema'])->value('value');
    expect($submission->status?->key())->toBe('needs_revision')
        ->and($scheme)->toBe("{$this->scheme->id}")
        ->and(RequiredFieldGuard::missingFields($submission)->pluck('label')->all())->toBe([]);
});

it('snapshots field labels for sent submissions only', function () {
    legacyInsert('submissions', [submRow(10), submRow(11, ['is_submitted' => 0])]);

    submRun();

    $sent = FormSubmission::query()->where('legacy_id', 10)->firstOrFail();
    expect($sent->submitted_field_labels)->toEqual(FieldLabelSnapshot::run($sent))
        ->and(FormSubmission::query()->where('legacy_id', 11)->value('submitted_field_labels'))->toBeNull();
});

it('copies the proposal and stores its v2 path', function () {
    putLegacy('private/proposal/10/p.pdf', '%PDF-1.4');
    legacyInsert('submissions', [submRow(10, ['proposal_file_path' => 'private/proposal/10/p.pdf'])]);

    submRun();

    $fieldId = FormV1Structure::forType(1)->fieldIds['proposal'];
    expect(DB::table('form_field_responses')->where('form_field_id', $fieldId)->value('value'))->toBe('legacy/proposal/10/p.pdf');
    Storage::disk('local')->assertExists('legacy/proposal/10/p.pdf');
});

it('migrates the submission without a proposal when the file is missing or rejected', function (string $path, FindingCode $code) {
    putLegacy('private/proposal/1/x.php', '<?php');
    $outside = tempnam(sys_get_temp_dir(), 'subm-outside-');
    file_put_contents($outside, '%PDF');
    symlink($outside, legacyStorage().'/private/proposal/1/link.pdf');
    legacyInsert('submissions', [submRow(10, ['proposal_file_path' => $path])]);

    $context = submRun();
    unlink($outside);

    $fieldId = FormV1Structure::forType(1)->fieldIds['proposal'];
    expect(ids($context->report, $code))->toBe([10])
        ->and(DB::table('form_field_responses')->where('form_field_id', $fieldId)->count())->toBe(0)
        ->and(FormSubmission::query()->where('legacy_id', 10)->exists())->toBeTrue();
})->with([
    'executable' => ['private/proposal/1/x.php', FindingCode::RejectedFile],
    'traversal' => ['private/../../.env', FindingCode::RejectedFile],
    'symlink out of root' => ['private/proposal/1/link.pdf', FindingCode::RejectedFile],
    'missing' => ['private/proposal/1/hilang.pdf', FindingCode::MissingFile],
]);

it('reports and skips an unknown status combination', function () {
    legacyInsert('submissions', [submRow(10, ['submission_status_id' => 3, 'is_submitted' => 0]), submRow(11)]);

    $context = submRun();

    expect(ids($context->report, FindingCode::UnknownStatus))->toBe([10])
        ->and(FormSubmission::query()->pluck('legacy_id')->all())->toBe([11]);
});

it('derives under review from an evaluation and approved from the admin decision', function () {
    legacyInsert('reviewer_submission_revisions', [['id' => 1, 'submission_id' => 10]]);
    legacyInsert('submission_evaluations', [['id' => 1, 'reviewer_submission_revision_id' => 1]]);
    legacyInsert('submissions', [submRow(10), submRow(11, ['submission_status_id' => 2, 'is_submitted' => 0])]);

    $context = submRun();

    expect(FormSubmission::query()->where('legacy_id', 10)->first()?->status?->key())->toBe('under_review')
        ->and(FormSubmission::query()->where('legacy_id', 11)->first()?->status?->key())->toBe('approved')
        ->and(FormSubmission::query()->where('legacy_id', 11)->value('is_submitted'))->toBeTrue()
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([11])
        ->and(DB::table('legacy_records')->whereIn('source_table', ['reviewer_submission_revisions', 'submission_evaluations'])->count())->toBe(0);
});

it('reports and skips a submission whose scheme, proposer, period or type was not migrated', function () {
    legacyInsert('submissions', [
        submRow(10, ['scheme_id' => 99]), submRow(11, ['user_profile_id' => 99]), submRow(12, ['submission_period_id' => 99]),
        submRow(13, ['submission_type_id' => 99]), submRow(14),
    ]);

    $context = submRun();

    expect(submOrphans($context))->toBe([10, 11, 12, 13])
        ->and(FormSubmission::query()->pluck('legacy_id')->all())->toBe([14]);
});

it('[BR-SM-01] keeps duplicate active v1 submissions', function () {
    legacyInsert('submissions', [submRow(10, ['submission_status_id' => 2]), submRow(11, ['submission_status_id' => 2])]);

    submRun();

    expect(FormSubmission::query()->where('is_submitted', true)->count())->toBe(2);
});

it('exposes the migrated submissions and their proposers to child steps', function () {
    legacyInsert('submissions', [submRow(10), submRow(11, ['user_profile_id' => 99])]);

    $context = submRun();

    $migrated = MigratedSubmissions::load($context);
    expect($migrated->find(10))->toBe(FormSubmission::query()->where('legacy_id', 10)->value('id'))
        ->and($migrated->find(11))->toBeNull()
        ->and($migrated->leaderProfile(10))->toBe(5);
});

it('archives its source tables once and counts rows', function () {
    legacyInsert('submissions', [submRow(10), submRow(11, ['user_profile_id' => 99])]);

    $context = submRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    $row = $context->report->toJson();
    expect([$count('submissions'), $count('submission_statuses'), $count('research_focuses')])->toBe([2, 4, 1])
        ->and($row)->toContain('"pengajuan"')->toContain('"form_submissions"');
});

it('keeps only whole rupiah as answers and reports the rest without changing the submission', function () {
    legacyInsert('submissions', [submRow(10, ['total_dana' => '15000000.50', 'dana_pribadi' => 'abc', 'dana_lain' => '2500000.00'])]);

    $context = submRun();

    $fields = FormV1Structure::forType(1)->fieldIds;
    $answers = DB::table('form_field_responses')->pluck('value', 'form_field_id')->all();
    $details = array_map(static fn ($finding): string => $finding->detail, $context->report->findingsOf(FindingCode::InvalidValue));
    expect($answers[$fields['dana_lain']])->toBe('2500000')
        ->and(array_key_exists($fields['total_dana'], $answers))->toBeFalse()
        ->and(array_key_exists($fields['dana_pribadi'], $answers))->toBeFalse()
        ->and($details)->toBe(['total_dana bukan rupiah bulat', 'dana_pribadi bukan rupiah bulat'])
        ->and(FormSubmission::query()->where('legacy_id', 10)->exists())->toBeTrue();
});

it('[W7] writes one submit audit entry per sent submission at its v1 creation time', function () {
    legacyInsert('submissions', [submRow(10), submRow(11, ['is_submitted' => 0])]);

    $context = submRun();

    $sent = FormSubmission::query()->where('legacy_id', 10)->firstOrFail();
    $entry = FirstSubmitAt::entries()->sole();
    $first = static fn (int $legacy): mixed => FormSubmission::query()->where('legacy_id', $legacy)->addSelect(['first' => FirstSubmitAt::subquery()])->value('first');
    expect($entry->subject_id)->toBe($sent->id)
        ->and($entry->causer_id)->toBe($this->profile->user_id)
        ->and($entry->getExtraProperty('legacy_id'))->toBe(10)
        ->and($first(10))->toBe('2024-02-01 11:00:00')
        ->and($first(11))->toBeNull()
        ->and(SubmissionYear::apply(FormSubmission::query(), 2024)->pluck('legacy_id')->all())->toBe([10])
        ->and($context->report->toJson())->toContain('"activity_log"');
});

it('[B31-a] applies the rule book to period rows used for submission times', function () {
    legacyInsert('submissions', [submRow(10, ['created_at' => null, 'updated_at' => null]), submRow(13, ['created_at' => '2023-05-05 00:00:00'])]);
    $rules = RuleBook::fromArray(['skip' => [], 'fix' => ['submission_periods' => [16 => ['open_time' => ['from' => 'created_at']]]]]);

    submRun(legacyContext(rules: $rules));

    expect(FormSubmission::query()->where('legacy_id', 10)->firstOrFail()->created_at?->format('Y-m-d H:i:s'))->toBe('2024-01-01 00:00:00');
});

it('[B31-b] never dates a submission before the v1 form anchor', function () {
    legacyInsert('submission_periods', [[
        'id' => 18, 'submission_category_id' => 1, 'period' => 'Tua', 'open_time' => '2022-01-01 00:00:00',
        'close_time' => '2024-03-01 00:00:00', 'last_progress_time' => '2024-06-30 17:00:00', 'created_at' => null, 'updated_at' => null,
    ]]);
    legacyInsert('submissions', [submRow(12, ['created_at' => null, 'updated_at' => null, 'submission_period_id' => 18]), submRow(13, ['created_at' => '2023-05-05 00:00:00'])]);

    $context = submRun();

    $submission = FormSubmission::query()->where('legacy_id', 12)->firstOrFail();
    $details = array_map(static fn ($finding): string => "{$finding->sourceId} {$finding->detail}", $context->report->findingsOf(FindingCode::DerivedValue));
    expect($submission->created_at?->format('Y-m-d H:i:s'))->toBe('2023-05-05 08:00:00')
        ->and(FormField::findOrFail(FormV1Structure::forType(1)->fieldIds['judul'])->isRequiredFor($submission))->toBeTrue()
        ->and($details)->toContain('12 created_at kosong, diturunkan dari jangkar Form v1');
});

it('derives a missing creation time from updated_at, then the period opening, then the form anchor', function () {
    legacyInsert('submission_periods', [[
        'id' => 17, 'submission_category_id' => 1, 'period' => 'Tanpa Buka', 'open_time' => null,
        'close_time' => '2024-03-01 00:00:00', 'last_progress_time' => '2024-06-30 17:00:00', 'created_at' => null, 'updated_at' => null,
    ]]);
    legacyInsert('submissions', [
        submRow(10, ['created_at' => null]), submRow(11, ['created_at' => null, 'updated_at' => null]),
        submRow(12, ['created_at' => null, 'updated_at' => null, 'submission_period_id' => 17]), submRow(13, ['created_at' => '2023-05-05 00:00:00']),
    ]);

    $context = submRun();

    $times = FormSubmission::query()->orderBy('legacy_id')->get()->map(static fn (FormSubmission $s): array => [
        $s->legacy_id, $s->created_at?->format('Y-m-d H:i:s'), $s->updated_at?->format('Y-m-d H:i:s'),
    ])->all();
    $details = array_map(static fn ($finding): string => "{$finding->sourceId} {$finding->detail}", $context->report->findingsOf(FindingCode::DerivedValue));
    $audit = FirstSubmitAt::entries()->where('subject_id', FormSubmission::query()->where('legacy_id', 11)->value('id'))->value('created_at');
    expect($times)->toBe([
        [10, '2024-03-01 11:00:00', '2024-03-01 11:00:00'],
        [11, '2024-01-05 08:00:00', '2024-01-05 08:00:00'],
        [12, '2023-05-05 08:00:00', '2023-05-05 08:00:00'],
        [13, '2023-05-05 08:00:00', '2024-03-01 11:00:00'],
    ])->and($details)->toBe([
        '10 created_at kosong, diturunkan dari updated_at',
        '11 created_at kosong, diturunkan dari open_time periode',
        '12 created_at kosong, diturunkan dari jangkar Form v1',
    ])->and(CarbonImmutable::parse((string) $audit)->format('Y-m-d H:i:s'))->toBe('2024-01-05 08:00:00')
        ->and(DB::table('form_field_responses')->whereNull('created_at')->count())->toBe(0);
});
