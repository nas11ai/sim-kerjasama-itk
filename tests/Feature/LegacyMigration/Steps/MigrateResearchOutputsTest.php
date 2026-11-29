<?php

use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleBook;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use App\Models\FormSubmission;
use Carbon\CarbonImmutable;
use Database\Seeders\OutputTypeDefinitionSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;

function migrateResearchOutputsTables(): void
{
    legacyFixture('submissions', 'publication_histories', 'articles', 'meeting_histories', 'books', 'pks', 'journal_types', 'meeting_types',
        'intellectual_properties', 'intellectual_property_files', 'intellectual_property_types', 'prototypes', 'prototype_files', 'prototype_types');
    legacyInsert('submissions', [['id' => 10, 'user_profile_id' => 1], ['id' => 11, 'user_profile_id' => 1]]);
    // Nama jenis jurnal seperti di dump v1.
    legacyInsert('journal_types', [['id' => 1, 'nama' => 'Jurnal Internasional'], ['id' => 2, 'nama' => ' Jurnal Nasional '], ['id' => 3, 'nama' => 'Lainnya']]);
    legacyInsert('meeting_types', [['id' => 1, 'nama' => 'Seminar']]);
    legacyInsert('intellectual_property_types', array_map(
        static fn (int $id, string $nama): array => ['id' => $id, 'nama' => $nama],
        [1, 2, 3, 4, 5, 6],
        ['Hak Cipta', ' Paten Sederhana ', 'Paten (Biasa)', 'Desain Industri', 'Merk', 'Rahasia Dagang'],
    ));
    legacyInsert('prototype_types', [['id' => 1, 'nama' => 'Produk Inovasi'], ['id' => 2, 'nama' => 'Lainnya']]);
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

it('[BR-RO-09] reports a required key whose v1 column is empty but not a blank optional one', function () {
    migrateResearchOutputsFixture();
    legacyInsert('meeting_histories', [['id' => 3, 'submission_id' => 10, 'judul' => 'M', 'tahun' => ' ', 'abstrak' => '']]);

    $context = migrateResearchOutputsRun();

    $metadata = json_decode((string) DB::table('research_outputs')->value('metadata'), true);
    $details = array_map(static fn ($finding): string => "{$finding->sourceTable}#{$finding->sourceId} {$finding->detail}", $context->report->findingsOf(FindingCode::InvalidValue));
    expect($metadata['year'])->toBeNull()->and($metadata['description'])->toBeNull()
        ->and($details)->toBe(['meeting_histories#3 tahun: kosong di v1']);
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
        ->and(migrateResearchOutputsCount($context, 'publication_histories.file_path_bukti'))->toBe([1, 1, 'research_output_files']);
});

it('counts a missing file as one source row and no target row', function () {
    migrateResearchOutputsFixture();
    migrateResearchOutputsPublication();

    $context = migrateResearchOutputsRun();

    expect(migrateResearchOutputsCount($context, 'publication_histories.file_path_bukti'))->toBe([1, 0, 'research_output_files']);
});

it('falls back to the submission update time and reports it', function () {
    $submission = migrateResearchOutputsFixture();
    DB::table('form_submissions')->where('id', $submission->id)->update(['updated_at' => '2024-06-07 08:09:10']);
    migrateResearchOutputsPublication(['created_at' => null, 'updated_at' => null, 'file_path_bukti' => null]);

    $context = migrateResearchOutputsRun();

    $output = DB::table('research_outputs')->first();
    expect((string) $output->created_at)->toBe((string) DB::table('form_submissions')->where('id', $submission->id)->value('updated_at'))
        ->and(ids($context->report, FindingCode::DerivedValue))->toContain(5);
});

it('fails without personal data when no created_at can be derived', function () {
    $submission = migrateResearchOutputsFixture();
    DB::table('form_submissions')->where('id', $submission->id)->update(['updated_at' => null]);
    migrateResearchOutputsPublication(['created_at' => null, 'file_path_bukti' => null]);

    expect(fn () => migrateResearchOutputsRun())->toThrow(RuntimeException::class, 'publication_histories#5');
});

it('reports an output whose submission has no proposer', function () {
    migrateResearchOutputsFixture();
    app(IdMap::class)->record('submissions', 11, 'form_submissions', 999999);
    migrateResearchOutputsPublication(['submission_id' => 11]);

    $context = migrateResearchOutputsRun();

    expect(ids($context->report, FindingCode::OrphanReference))->toBe([5])
        ->and(DB::table('research_outputs')->count())->toBe(0);
});

it('honours a skip rule', function () {
    migrateResearchOutputsFixture();
    migrateResearchOutputsPublication();
    $context = legacyContext(rules: RuleBook::fromArray(['skip' => ['publication_histories' => [5 => 'uji']], 'fix' => []]));

    (new MigrateResearchOutputs)->run($context);

    expect(ids($context->report, FindingCode::SkippedByRule))->toBe([5])
        ->and(DB::table('research_outputs')->count())->toBe(0);
});

it('maps the national journal type of the dump', function () {
    migrateResearchOutputsFixture();
    migrateResearchOutputsPublication(['journal_type_id' => 2, 'file_path_bukti' => null]);

    $context = migrateResearchOutputsRun();

    expect(json_decode((string) DB::table('research_outputs')->value('metadata'), true)['journal_type'])->toBe('national')
        ->and(array_map(static fn ($finding): string => $finding->detail, $context->report->findingsOf(FindingCode::InvalidValue)))->not->toContain('journal_type_id: dikosongkan');
});

it('empties an unknown journal type and reports it', function () {
    migrateResearchOutputsFixture();
    migrateResearchOutputsPublication(['journal_type_id' => 99, 'file_path_bukti' => null]);

    $context = migrateResearchOutputsRun();

    expect(json_decode((string) DB::table('research_outputs')->value('metadata'), true)['journal_type'])->toBeNull()
        ->and(ids($context->report, FindingCode::InvalidValue))->toContain(5);
});

/**
 * @return array{0: int, 1: int, 2: string}|null baris sumber, baris target, tabel target
 */
function migrateResearchOutputsCount(MigrationContext $context, string $source): ?array
{
    foreach (json_decode($context->report->toJson(), true)['counts'] as $count) {
        if ($count['source_table'] === $source) {
            return [$count['source_rows'], $count['target_rows'], $count['target_table']];
        }
    }

    return null;
}

/**
 * @param  array<string, string|int|null>  $override
 */
function migrateResearchOutputsIp(int $id, array $override = []): void
{
    legacyInsert('intellectual_properties', [[
        'id' => $id, 'submission_id' => 10, 'intellectual_property_type_id' => 1, 'judul_penelitian' => 'HKI '.$id,
        'tanggal' => '2025-08-01', 'created_at' => '2025-08-02 00:00:00', ...$override,
    ]]);
}

it('maps an intellectual property with its files in order', function () {
    migrateResearchOutputsFixture();
    putLegacy('private/hki/a.pdf', 'aa');
    putLegacy('private/hki/b.pdf', 'bbb');
    migrateResearchOutputsIp(1);
    legacyInsert('intellectual_property_files', [
        ['id' => 2, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/b.pdf'],
        ['id' => 1, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/a.pdf'],
    ]);

    $context = migrateResearchOutputsRun();

    $output = DB::table('research_outputs')->where('output_type', 'ip')->first();
    expect(json_decode($output->metadata, true))->toEqual([
        'title' => 'HKI 1', 'ip_type' => 'copyright', 'registration_number' => null, 'registration_date' => '2025-08-01', 'status' => null,
    ])
        ->and(DB::table('research_output_files')->where('research_output_id', $output->id)->orderBy('id')->pluck('size', 'original_name')->all())
        ->toBe(['Bukti HKI 1.pdf' => 2, 'Bukti HKI 2.pdf' => 3])
        ->and(migrateResearchOutputsCount($context, 'intellectual_property_files'))->toBe([2, 2, 'research_output_files']);
});

it('maps every used v1 ip type', function () {
    migrateResearchOutputsFixture();
    foreach ([2, 3, 4, 5, 6] as $type) {
        migrateResearchOutputsIp($type, ['intellectual_property_type_id' => $type]);
    }

    $context = migrateResearchOutputsRun();

    $types = DB::table('research_outputs')->orderBy('id')->get()->map(fn (object $o): ?string => json_decode($o->metadata, true)['ip_type'])->all();
    expect($types)->toBe(['simple_patent', 'patent', 'industrial_design', 'trademark', null])
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([6]);
});

it('dates an undated intellectual property by its oldest file', function () {
    migrateResearchOutputsFixture();
    putLegacy('private/hki/a.pdf', 'aa');
    putLegacy('private/hki/b.pdf', 'bb');
    migrateResearchOutputsIp(1, ['created_at' => null]);
    legacyInsert('intellectual_property_files', [
        ['id' => 1, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/a.pdf', 'created_at' => '2025-09-09 00:00:00'],
        ['id' => 2, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/b.pdf', 'created_at' => '2025-09-01 00:00:00'],
    ]);

    $context = migrateResearchOutputsRun();

    $created = (string) DB::table('research_outputs')->value('created_at');
    expect(CarbonImmutable::parse($created)->utc()->format('Y-m-d H:i:s'))->toBe('2025-09-01 00:00:00')
        ->and(ids($context->report, FindingCode::DerivedValue))->toContain(1);
});

it('maps every prototype type to other', function () {
    migrateResearchOutputsFixture();
    legacyInsert('prototypes', [
        ['id' => 1, 'prototype_type_id' => 1, 'submission_id' => 10, 'judul_penelitian' => 'Alat', 'deskripsi' => 'Uraian'],
        ['id' => 2, 'prototype_type_id' => 2, 'submission_id' => 10, 'judul_penelitian' => 'Alat 2'],
    ]);

    migrateResearchOutputsRun();

    $metadata = DB::table('research_outputs')->where('output_type', 'prototype')->orderBy('id')->get()
        ->map(fn (object $o): array => json_decode($o->metadata, true))->all();
    expect($metadata)->toEqual([
        ['name' => 'Alat', 'prototype_type' => 'other', 'description' => 'Uraian'],
        ['name' => 'Alat 2', 'prototype_type' => 'other', 'description' => null],
    ]);
});

it('keeps a prototype without files', function () {
    migrateResearchOutputsFixture();
    legacyInsert('prototypes', [['id' => 1, 'prototype_type_id' => 1, 'submission_id' => 10, 'judul_penelitian' => 'Alat', 'created_at' => '2025-01-01 00:00:00']]);

    $context = migrateResearchOutputsRun();

    expect(DB::table('research_outputs')->where('output_type', 'prototype')->count())->toBe(1)
        ->and(DB::table('research_output_files')->count())->toBe(0)
        ->and($context->report->findings())->toBe([]);
});

it('reports child files of unmigrated parents', function () {
    migrateResearchOutputsFixture();
    putLegacy('private/proto/a.pdf', 'aa');
    legacyInsert('prototypes', [['id' => 1, 'prototype_type_id' => 1, 'submission_id' => 11, 'judul_penelitian' => 'Alat']]);
    legacyInsert('prototype_files', [['id' => 7, 'prototype_id' => 1, 'file_path' => 'private/proto/a.pdf']]);

    $context = migrateResearchOutputsRun();

    $orphans = array_filter($context->report->findingsOf(FindingCode::OrphanReference), fn ($f) => $f->sourceTable === 'prototype_files');
    expect(array_map(fn ($f) => $f->sourceId, array_values($orphans)))->toBe([7])
        ->and(DB::table('research_output_files')->count())->toBe(0);
});

it('[B36] passes child file rows through the skip and fix rules', function () {
    migrateResearchOutputsFixture();
    putLegacy('private/hki/a.pdf', 'aa');
    putLegacy('private/hki/b.pdf', 'bbb');
    putLegacy('private/hki/c.pdf', 'c');
    migrateResearchOutputsIp(1);
    legacyInsert('intellectual_property_files', [
        ['id' => 1, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/a.pdf'],
        ['id' => 2, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/b.pdf'],
        ['id' => 3, 'intellectual_property_id' => 1, 'file_path' => 'private/hki/c.pdf'],
    ]);
    $context = legacyContext(rules: RuleBook::fromArray([
        'skip' => ['intellectual_property_files' => [2 => 'uji']],
        'fix' => ['intellectual_property_files' => [3 => ['file_path' => null]]],
    ]));

    (new MigrateResearchOutputs)->run($context);

    expect(DB::table('research_output_files')->pluck('size')->all())->toBe([2])
        ->and(array_map(static fn ($f) => $f->reference(), $context->report->findingsOf(FindingCode::SkippedByRule)))->toBe(['intellectual_property_files#2'])
        ->and($context->report->findingsOf(FindingCode::MissingFile))->toBe([]);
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
