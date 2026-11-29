<?php

use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\FindingCode;

function colTextRow(): LegacyRow
{
    return LegacyRow::of('submission_student_members', (object) ['id' => 7]);
}

it('reads the column length from the target schema', function () {
    $text = new ColumnText(legacyContext(), 'mahasiswa');

    expect($text->length('student_members.name'))->toBe(191)
        ->and($text->length('submission_partners.description'))->toBeNull();
});

it('cuts multibyte text to the column length by character and names the column', function () {
    $context = legacyContext();

    $cut = (new ColumnText($context, 'mahasiswa'))->fit(colTextRow(), 'student_members.name', str_repeat('é', 200));

    $details = array_map(static fn ($finding): string => $finding->detail, $context->report->findingsOf(FindingCode::InvalidValue));
    expect(mb_strlen($cut))->toBe(191)
        ->and($cut)->toBe(str_repeat('é', 191))
        ->and(ids($context->report, FindingCode::InvalidValue))->toBe([7])
        ->and($details)->toBe(['name dipotong ke 191 karakter']);
});

it('keeps text that fits and leaves room for a suffix', function () {
    $context = legacyContext();
    $text = new ColumnText($context, 'periode');

    expect($text->fit(colTextRow(), 'student_members.name', str_repeat('é', 191)))->toBe(str_repeat('é', 191))
        ->and($context->report->findings())->toBe([])
        ->and(mb_strlen($text->fit(colTextRow(), 'student_members.name', str_repeat('a', 191), 9)))->toBe(182)
        ->and($text->fits('student_members.student_id', str_repeat('1', 191)))->toBeTrue()
        ->and($text->fits('student_members.student_id', str_repeat('1', 192)))->toBeFalse();
});
