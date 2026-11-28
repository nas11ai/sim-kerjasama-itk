<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use App\Models\FormSubmission;
use Carbon\CarbonImmutable;
use Database\Seeders\OutputTypeDefinitionSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;

function migrateResearchOutputsTables(): void
{
    legacyFixture('submissions', 'publication_histories', 'articles', 'meeting_histories', 'books', 'pks', 'journal_types', 'meeting_types');
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 1]]);
    legacyInsert('journal_types', [['id' => 1, 'nama' => 'Internasional'], ['id' => 2, 'nama' => ' Nasional '], ['id' => 3, 'nama' => 'Lainnya']]);
    legacyInsert('meeting_types', [['id' => 1, 'nama' => 'Seminar']]);
}

function migrateResearchOutputsFixture(): FormSubmission
{
    migrateResearchOutputsTables();
    $submission = FormSubmission::factory()->create();
    app(IdMap::class)->record('submissions', 10, 'form_submissions', $submission->id);

    return $submission;
}

function migrateResearchOutputsRun(): MigrationContext
{
    $context = legacyContext();
    (new MigrateResearchOutputs)->run($context);

    return $context;
}

/**
 * @param  array<string, string|int|null>  $override
 */
function migrateResearchOutputsPublication(array $override = []): void
{
    legacyInsert('publication_histories', [[
        'id' => 5, 'submission_id' => 10, 'tahun' => '2024 (submitted)', 'judul' => ' Judul Artikel ', 'journal_type_id' => 1,
        'url' => 'https://j.id/1', 'nama_jurnal' => 'Jurnal X', 'file_path_bukti' => 'private/bukti/a.pdf',
        'created_at' => '2024-02-01 03:00:00', 'updated_at' => '2024-03-01 03:00:00', ...$override,
    ]]);
}

it('maps a publication to an article with every spec key', function () {
    $submission = migrateResearchOutputsFixture();
    putLegacy('private/bukti/a.pdf', 'abc');
    migrateResearchOutputsPublication();

    $context = migrateResearchOutputsRun();

    $output = DB::table('research_outputs')->first();
    $file = DB::table('research_output_files')->first();
    expect($output->output_type)->toBe('article')
        ->and(json_decode($output->metadata, true))->toEqual([
            'title' => 'Judul Artikel', 'journal_name' => 'Jurnal X', 'journal_type' => 'international',
            'year' => 2024, 'doi' => null, 'url' => 'https://j.id/1',
        ])
        ->and($output->created_by)->toBe($submission->submitted_by)
        ->and($output->form_submission_id)->toBe($submission->id)
        ->and(CarbonImmutable::parse((string) $output->created_at)->utc()->format('Y-m-d H:i:s'))->toBe('2024-02-01 03:00:00')
        ->and(ids($context->report, FindingCode::DerivedValue))->toBe([5])
        ->and($file->original_name)->toBe('Bukti Artikel 1.pdf')
        ->and($file->size)->toBe(3)
        ->and($file->research_output_id)->toBe($output->id)
        ->and(app(IdMap::class)->find('publication_histories', 5, 'research_outputs'))->toBe($output->id);
});

it('leaves spec keys without a v1 column empty', function () {
    migrateResearchOutputsFixture();
    legacyInsert('articles', [['id' => 1, 'submission_id' => 10, 'judul' => 'A', 'url' => 'https://a.id', 'tanggal' => '2023-05-06']]);
    legacyInsert('books', [['id' => 2, 'submission_id' => 10, 'judul_buku' => 'B', 'tanggal' => '2022-01-02']]);
    legacyInsert('meeting_histories', [['id' => 3, 'submission_id' => 10, 'judul' => 'M', 'tahun' => '2021', 'abstrak' => 'Abs', 'meeting_type_id' => 1]]);

    migrateResearchOutputsRun();

    $metadata = fn (string $type): array => json_decode((string) DB::table('research_outputs')->where('output_type', $type)->value('metadata'), true);
    expect($metadata('article'))->toEqual(['title' => 'A', 'journal_name' => null, 'journal_type' => null, 'year' => 2023, 'doi' => null, 'url' => 'https://a.id'])
        ->and($metadata('book'))->toEqual(['title' => 'B', 'publisher' => null, 'year' => 2022, 'isbn' => null])
        ->and($metadata('meeting'))->toEqual(['title' => 'M', 'meeting_type' => null, 'year' => 2021, 'description' => 'Abs']);
});

it('maps a pks with an open end date', function () {
    migrateResearchOutputsFixture();
    legacyInsert('pks', [['id' => 1, 'submission_id' => 10, 'judul_pks' => 'P', 'pihak_terlibat' => 'ITK dan Mitra', 'tanggal_mulai' => '2024-01-01', 'tanggal_selesai' => null]]);

    migrateResearchOutputsRun();

    expect(json_decode((string) DB::table('research_outputs')->value('metadata'), true))->toEqual([
        'title' => 'P', 'involved_parties' => 'ITK dan Mitra', 'start_date' => '2024-01-01', 'end_date' => null, 'description' => null,
    ]);
});

it('empties invalid values and reports them', function () {
    migrateResearchOutputsFixture();
    migrateResearchOutputsPublication(['url' => 'www.x', 'tahun' => 'Belum terbit', 'file_path_bukti' => null]);

    $context = migrateResearchOutputsRun();

    $metadata = json_decode((string) DB::table('research_outputs')->value('metadata'), true);
    expect($metadata['url'])->toBeNull()->and($metadata['year'])->toBeNull()
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([5, 5]);
});

it('skips outputs of unmigrated submissions', function () {
    migrateResearchOutputsFixture();
    migrateResearchOutputsPublication(['submission_id' => 11]);

    $context = migrateResearchOutputsRun();

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([5])
        ->and(DB::table('research_outputs')->count())->toBe(0);
});

it('keeps the output when its file is missing', function () {
    migrateResearchOutputsFixture();
    migrateResearchOutputsPublication();

    $context = migrateResearchOutputsRun();

    expect(DB::table('research_outputs')->count())->toBe(1)
        ->and(DB::table('research_output_files')->count())->toBe(0)
        ->and(ids($context->report, FindingCode::MissingFile))->toBe([5]);
});

it('archives every source table once and counts rows and files', function () {
    migrateResearchOutputsFixture();
    putLegacy('private/bukti/a.pdf', 'abc');
    migrateResearchOutputsPublication();

    $context = migrateResearchOutputsRun();

    $count = static fn (string $table): int => DB::table('legacy_records')->where('source_table', $table)->count();
    expect([$count('publication_histories'), $count('journal_types'), $count('meeting_types')])->toBe([1, 3, 1])
        ->and($context->report->toJson())->toContain('"publication_histories.file_path_bukti"')->toContain('"research_output_files"');
});

it('shows a migrated output with empty required keys', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(OutputTypeDefinitionSeeder::class);
    $fx = outputUploadFixture();
    $fx['user']->assignRole('researcher');
    migrateResearchOutputsTables();
    app(IdMap::class)->record('submissions', 10, 'form_submissions', $fx['submission']->id);
    legacyInsert('articles', [['id' => 1, 'submission_id' => 10, 'judul' => 'A', 'tanggal' => '2023-05-06']]);

    migrateResearchOutputsRun();

    $output = DB::table('research_outputs')->first();
    $this->actingAs($fx['user'])->get(route('research-outputs.show', $output->id))->assertOk();
    $this->actingAs($fx['user'])->get(route('user.submissions.show', $fx['submission']))->assertOk();
});
