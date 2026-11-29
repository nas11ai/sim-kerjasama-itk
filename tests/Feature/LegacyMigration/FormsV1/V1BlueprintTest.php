<?php

use App\LegacyMigration\FormsV1\TypeUsage;
use App\LegacyMigration\FormsV1\V1Blueprint;
use App\LegacyMigration\Report\FindingCode;

function blueprintFixture(): void
{
    legacyFixture('submission_types', 'submissions', 'monevs', 'submission_monevs', 'file_type_formats', 'file_types', 'submission_additional_files');
    legacyInsert('submission_types', [['id' => 1, 'nama' => 'A'], ['id' => 3, 'nama' => 'C'], ['id' => 4, 'nama' => 'D'], ['id' => 5, 'nama' => 'E']]);
    legacyInsert('submissions', [
        ['id' => 10, 'submission_type_id' => 1], ['id' => 11, 'submission_type_id' => 4], ['id' => 12, 'submission_type_id' => 5],
    ]);
    legacyInsert('monevs', [['id' => 1, 'nama' => 'Monev70A'], ['id' => 2, 'nama' => 'Monev 100 A'], ['id' => 3, 'nama' => 'Monev Lain']]);
    legacyInsert('file_type_formats', [['id' => 1, 'nama' => 'pdf'], ['id' => 2, 'nama' => ' URL ']]);
    legacyInsert('file_types', [
        ['id' => 1, 'file_type_format_id' => 1, 'nama' => ' Laporan (70%) '],
        ['id' => 2, 'file_type_format_id' => 1, 'nama' => 'Slide 100% PDF'],
        ['id' => 3, 'file_type_format_id' => 2, 'nama' => 'Tautan Video'],
        ['id' => 4, 'file_type_format_id' => 1, 'nama' => 'Tak Dipakai'],
    ]);
}

function labels(array $fields): array
{
    return array_map(static fn ($f) => $f->fileTypeId, $fields);
}

it('numbers cycles by the percents a type actually uses', function () {
    blueprintFixture();
    legacyInsert('submission_additional_files', [
        ['id' => 1, 'submission_id' => 10, 'file_type_id' => 1], ['id' => 2, 'submission_id' => 10, 'file_type_id' => 2],
        ['id' => 3, 'submission_id' => 10, 'file_type_id' => 3],
    ]);
    legacyInsert('submission_monevs', [['id' => 1, 'submission_id' => 11, 'monev_id' => 2]]);
    legacyInsert('submission_additional_files', [['id' => 4, 'submission_id' => 11, 'file_type_id' => 3]]);

    $usages = TypeUsage::read(legacyContext(), 'form-v1');
    $one = V1Blueprint::from($usages[1]);
    $four = V1Blueprint::from($usages[4]);

    expect(array_keys($usages))->toBe([1, 3, 4, 5])
        ->and($usages[1]->percents)->toBe([70, 100])
        ->and(array_map('labels', $one->cycles()))->toBe([1 => [1], 2 => [2, 3]])
        ->and(array_map('labels', $four->cycles()))->toBe([1 => [3]])
        ->and($four->cycleCount())->toBe(1)
        ->and(V1Blueprint::from($usages[3])->cycles())->toBe([])
        ->and(V1Blueprint::from($usages[3])->cycleCount())->toBe(0);
});

it('puts a type with only unnumbered files in one monev cycle', function () {
    blueprintFixture();
    legacyInsert('submission_additional_files', [['id' => 1, 'submission_id' => 12, 'file_type_id' => 4]]);

    $blueprint = V1Blueprint::from(TypeUsage::read(legacyContext(), 'form-v1')[5]);

    expect($blueprint->cycleCount())->toBe(1)
        ->and(array_map('labels', $blueprint->cycles()))->toBe([1 => [4]]);
});

it('marks URL file types and trims labels', function () {
    blueprintFixture();
    legacyInsert('submission_additional_files', [
        ['id' => 1, 'submission_id' => 10, 'file_type_id' => 1], ['id' => 2, 'submission_id' => 10, 'file_type_id' => 3],
    ]);

    $fields = TypeUsage::read(legacyContext(), 'form-v1')[1]->fileTypes;

    expect($fields[0]->label)->toBe('Laporan (70%)')
        ->and($fields[0]->isUrl)->toBeFalse()
        ->and($fields[0]->percent)->toBe(70)
        ->and($fields[1]->isUrl)->toBeTrue()
        ->and($fields[1]->percent)->toBeNull();
});

it('gives the cycle number of a percent', function () {
    blueprintFixture();
    legacyInsert('submission_additional_files', [['id' => 1, 'submission_id' => 10, 'file_type_id' => 1], ['id' => 2, 'submission_id' => 10, 'file_type_id' => 2]]);
    legacyInsert('submission_monevs', [['id' => 1, 'submission_id' => 11, 'monev_id' => 2]]);

    $usages = TypeUsage::read(legacyContext(), 'form-v1');

    expect(V1Blueprint::from($usages[1])->cycleOf(70))->toBe(1)
        ->and(V1Blueprint::from($usages[1])->cycleOf(100))->toBe(2)
        ->and(V1Blueprint::from($usages[4])->cycleOf(100))->toBe(1)
        ->and(V1Blueprint::from($usages[4])->cycleOf(70))->toBeNull();
});

it('reads the percent from the v1 name, not from the suffixed label', function () {
    blueprintFixture();
    legacyInsert('file_types', [['id' => 70, 'file_type_format_id' => 1, 'nama' => 'Logbook'], ['id' => 71, 'file_type_format_id' => 1, 'nama' => 'Logbook']]);
    legacyInsert('submission_additional_files', [['id' => 1, 'submission_id' => 10, 'file_type_id' => 70]]);

    $fields = TypeUsage::read(legacyContext(), 'form-v1')[1]->fileTypes;

    expect($fields[0]->label)->toBe('Logbook (v1 #70)')
        ->and($fields[0]->percent)->toBeNull();
});

it('reports a monev name without a percent and ignores it', function () {
    blueprintFixture();
    legacyInsert('submission_monevs', [['id' => 1, 'submission_id' => 10, 'monev_id' => 3]]);
    $context = legacyContext();

    $usages = TypeUsage::read($context, 'form-v1');

    expect(ids($context->report, FindingCode::InvalidValue))->toBe([3])
        ->and($usages[1]->percents)->toBe([])
        ->and(V1Blueprint::from($usages[1])->cycleCount())->toBe(0);
});
