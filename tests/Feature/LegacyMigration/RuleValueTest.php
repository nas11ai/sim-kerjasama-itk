<?php

use App\LegacyMigration\RuleValue;

it('narrows a string and returns null for any other shape', function () {
    expect((new RuleValue('akun uji'))->string())->toBe('akun uji')
        ->and((new RuleValue(5))->string())->toBeNull()
        ->and((new RuleValue(null))->isNull())->toBeTrue()
        ->and((new RuleValue(''))->isNull())->toBeFalse();
});

it('wraps every array entry and keeps its key', function () {
    $entries = (new RuleValue(['from' => 'b', 7 => null]))->entries();

    expect($entries)->toHaveKeys(['from', 7])
        ->and($entries['from']->string())->toBe('b')
        ->and($entries[7]->isNull())->toBeTrue()
        ->and((new RuleValue('x'))->entries())->toBeNull();
});

it('returns an int only for a real PHP int', function () {
    expect((new RuleValue(5))->int())->toBe(5)
        ->and((new RuleValue('5'))->int())->toBeNull()
        ->and((new RuleValue(5.0))->int())->toBeNull()
        ->and((new RuleValue(null))->int())->toBeNull();
});
