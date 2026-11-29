<?php

use App\Enums\SubmissionKind;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Verify\Invariants\OutputInvariants;
use App\Models\FormSubmission;
use App\Models\Scheme;
use App\Models\SubmissionType;
use App\States\Submission\Approved;
use App\States\Submission\UnderReview;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

function outputInvariantsSubmission(int $legacyId, string $status = Approved::class, SubmissionKind $kind = SubmissionKind::Research): FormSubmission
{
    $type = SubmissionType::query()->firstOrCreate(['name' => $kind->label()], ['kind' => $kind, 'is_active' => true]);
    $scheme = Scheme::factory()->create(['submission_type_id' => $type->id]);

    return FormSubmission::factory()->create(['legacy_id' => $legacyId, 'status' => $status, 'is_submitted' => true, 'scheme_id' => $scheme->id]);
}

/**
 * @param  array<string, string|int|null>  $metadata
 */
function outputInvariantsOutput(FormSubmission $submission, string $type, array $metadata, int $files = 0): int
{
    $id = DB::table('research_outputs')->insertGetId([
        'form_submission_id' => $submission->id, 'output_type' => $type, 'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
        'created_by' => $submission->submitted_by, 'created_at' => now(), 'updated_at' => now(),
    ]);
    for ($n = 1; $n <= $files; $n++) {
        DB::table('research_output_files')->insert([
            'research_output_id' => $id, 'file_path' => "research-outputs/{$id}/{$n}.pdf", 'original_name' => "Bukti {$n}.pdf", 'size' => 4,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $id;
}

/**
 * @return array<string, string|int|null>
 */
function outputInvariantsArticle(?string $journalName = 'Jurnal', ?string $journalType = 'national'): array
{
    return ['title' => 'Judul', 'journal_name' => $journalName, 'journal_type' => $journalType, 'year' => 2024, 'doi' => null, 'url' => null];
}

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

it('accepts output keys v1 never stored but flags invalid ones', function () {
    $submission = outputInvariantsSubmission(70);
    outputInvariantsOutput($submission, 'article', outputInvariantsArticle());
    $blank = outputInvariantsOutput($submission, 'article', outputInvariantsArticle(null, null));
    app(IdMap::class)->record('articles', 1, 'research_outputs', $blank);
    $invalid = outputInvariantsOutput($submission, 'article', outputInvariantsArticle(null, 'x'));
    outputInvariantsOutput(FormSubmission::factory()->create(['status' => Approved::class]), 'article', outputInvariantsArticle(null, 'x'));

    $report = legacyVerify(app(OutputInvariants::class));

    expect(verifyLines($report, FindingCode::AcceptedException))->toBe([
        "research_outputs#{$blank}: BR-RO-09: isian wajib tanpa sumber v1: journal_name, journal_type",
    ])->and(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "research_outputs#{$invalid}: BR-RO-09: isian tidak valid: journal_name, journal_type",
    ]);
});

it('[BR-RO-09] accepts a blank key only without a v1 source or with an invalid_value finding', function () {
    $submission = outputInvariantsSubmission(76);
    $ids = app(IdMap::class);
    $unsourced = outputInvariantsOutput($submission, 'article', outputInvariantsArticle(null, null));
    $ids->record('articles', 2, 'research_outputs', $unsourced);
    $lost = outputInvariantsOutput($submission, 'article', outputInvariantsArticle('Jurnal', null));
    $ids->record('publication_histories', 2, 'research_outputs', $lost);
    $emptied = outputInvariantsOutput($submission, 'article', [...outputInvariantsArticle(), 'year' => null]);
    $ids->record('publication_histories', 5, 'research_outputs', $emptied);
    $migrate = new MigrationReport;
    $migrate->add(new Finding('luaran', FindingCode::InvalidValue, 'publication_histories', 5, 'tahun: dikosongkan', column: 'tahun'));
    $migrate->add(new Finding('luaran', FindingCode::InvalidValue, 'articles', 2, 'url: dikosongkan', column: 'url'));

    $report = legacyVerify(app(OutputInvariants::class), $migrate->toJson());

    expect(verifyLines($report, FindingCode::AcceptedException))->toBe([
        "research_outputs#{$unsourced}: BR-RO-09: isian wajib tanpa sumber v1: journal_name, journal_type",
        "research_outputs#{$emptied}: BR-RO-09: nilai v1 kosong atau tidak sah, dikosongkan: year",
    ])->and(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "research_outputs#{$lost}: BR-RO-09: isian wajib kosong tanpa temuan invalid_value: journal_type",
    ]);
});

it('[B37] matches an invalid_value finding to the blank key of its own column only', function () {
    $submission = outputInvariantsSubmission(77);
    $ids = app(IdMap::class);
    $other = outputInvariantsOutput($submission, 'article', [...outputInvariantsArticle(), 'journal_type' => null]);
    $ids->record('publication_histories', 6, 'research_outputs', $other);
    $own = outputInvariantsOutput($submission, 'article', [...outputInvariantsArticle(), 'journal_type' => null]);
    $ids->record('publication_histories', 7, 'research_outputs', $own);
    $migrate = new MigrationReport;
    $migrate->add(new Finding('luaran', FindingCode::InvalidValue, 'publication_histories', 6, 'url: dikosongkan', column: 'url'));
    $migrate->add(new Finding('luaran', FindingCode::InvalidValue, 'publication_histories', 7, 'journal_type_id: dikosongkan', column: 'journal_type_id'));

    $report = legacyVerify(app(OutputInvariants::class), $migrate->toJson());

    expect(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "research_outputs#{$other}: BR-RO-09: isian wajib kosong tanpa temuan invalid_value: journal_type",
    ])->and(verifyLines($report, FindingCode::AcceptedException))->toBe([
        "research_outputs#{$own}: BR-RO-09: nilai v1 kosong atau tidak sah, dikosongkan: journal_type",
    ]);
});

it('[B37] flags a required key stored as empty text instead of null', function () {
    $submission = outputInvariantsSubmission(78);
    $empty = outputInvariantsOutput($submission, 'article', [...outputInvariantsArticle(), 'journal_name' => '  ']);
    app(IdMap::class)->record('publication_histories', 8, 'research_outputs', $empty);
    $migrate = new MigrationReport;
    $migrate->add(new Finding('luaran', FindingCode::InvalidValue, 'publication_histories', 8, 'nama_jurnal: dikosongkan', column: 'nama_jurnal'));

    $report = legacyVerify(app(OutputInvariants::class), $migrate->toJson());

    expect(verifyLines($report, FindingCode::InvariantViolation))->toBe([
        "research_outputs#{$empty}: BR-RO-09: isian berupa teks kosong, bukan null: journal_name",
    ])->and(verifyLines($report, FindingCode::AcceptedException))->toBe([]);
});

it('accepts a pks on a research submission as P15', function () {
    $pks = ['title' => 'Kerja sama', 'involved_parties' => 'Mitra', 'start_date' => '2024-01-02', 'end_date' => null, 'description' => null];
    $research = outputInvariantsOutput(outputInvariantsSubmission(71), 'pks', $pks);
    outputInvariantsOutput(outputInvariantsSubmission(72, kind: SubmissionKind::CommunityService), 'pks', $pks);

    expect(verifyLines(legacyVerify(app(OutputInvariants::class)), FindingCode::AcceptedException))->toBe([
        "research_outputs#{$research}: BR-RO-02: pks hanya untuk Pengabdian kepada Masyarakat, pengajuan bergolongan Penelitian (P15)",
    ]);
});

it('flags outputs under a running submission or of an unknown type', function () {
    $running = outputInvariantsOutput(outputInvariantsSubmission(73, UnderReview::class), 'article', outputInvariantsArticle());
    $unknown = outputInvariantsOutput(outputInvariantsSubmission(74), 'poster', ['title' => 'Poster']);

    expect(verifyLines(legacyVerify(app(OutputInvariants::class)), FindingCode::InvariantViolation))->toBe([
        "research_outputs#{$running}: BR-RO-01: induk berstatus under_review",
        "research_outputs#{$unknown}: BR-RO-05: output_type poster tidak terdaftar",
    ]);
});

it('accepts an ip without files and says why', function () {
    legacyFixture('intellectual_property_files', 'prototype_files');
    $submission = outputInvariantsSubmission(75);
    $ip = ['title' => 'HKI', 'ip_type' => 'copyright', 'registration_number' => null, 'registration_date' => null, 'status' => null];
    $lost = outputInvariantsOutput($submission, 'ip', $ip);
    $none = outputInvariantsOutput($submission, 'ip', $ip);
    outputInvariantsOutput($submission, 'ip', $ip, files: 1);
    $prototype = outputInvariantsOutput($submission, 'prototype', ['name' => 'Alat', 'prototype_type' => 'other', 'description' => null]);
    $ids = app(IdMap::class);
    $ids->record('intellectual_properties', 5, 'research_outputs', $lost);
    $ids->record('intellectual_properties', 6, 'research_outputs', $none);
    $ids->record('prototypes', 3, 'research_outputs', $prototype);
    legacyInsert('intellectual_property_files', [['id' => 9, 'intellectual_property_id' => 5]]);
    DB::table('legacy_files')->insert([
        'source_table' => 'intellectual_property_files', 'source_id' => 9, 'source_column' => 'file_path', 'source_path' => 'private/hki/9.pdf',
        'target_path' => null, 'target_disk' => 'local', 'status' => 'missing',
    ]);

    expect(verifyLines(legacyVerify(app(OutputInvariants::class)), FindingCode::AcceptedException))->toBe([
        "research_outputs#{$lost}: BR-RO-04: ip tanpa file bukti, file v1 tidak tersalin",
        "research_outputs#{$none}: BR-RO-04: ip tanpa file bukti, v1 tanpa file",
        "research_outputs#{$prototype}: BR-RO-04: prototype tanpa file bukti, v1 tanpa file",
    ]);
});
