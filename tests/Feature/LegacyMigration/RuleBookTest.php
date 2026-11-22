<?php

use App\LegacyMigration\Exceptions\InvalidRule;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\RuleBook;

/**
 * @param  array<string, mixed>  $data
 */
function rules(array $data): RuleBook
{
    $path = tempnam(sys_get_temp_dir(), 'rules').'.php';
    file_put_contents($path, '<?php return '.var_export($data, true).';');

    return RuleBook::fromFile($path);
}

it('moves a shifted value and clears its old column', function () {
    $book = rules(['skip' => [], 'fix' => ['user_profiles' => [2 => ['avatar_file_path' => ['from' => 'kedaireka_id'], 'kedaireka_id' => null]]]]);
    $fixed = $book->apply(LegacyRow::of('user_profiles', (object) ['id' => 2, 'kedaireka_id' => 'a.png', 'avatar_file_path' => null]));

    expect($fixed->nullableString('avatar_file_path'))->toBe('a.png')
        ->and($fixed->nullableString('kedaireka_id'))->toBeNull();
});

it('swaps two columns using the original values', function () {
    $book = rules(['skip' => [], 'fix' => ['t' => [1 => ['a' => ['from' => 'b'], 'b' => ['from' => 'a']]]]]);
    $fixed = $book->apply(LegacyRow::of('t', (object) ['id' => 1, 'a' => 'x', 'b' => 'y']));

    expect([$fixed->string('a'), $fixed->string('b')])->toBe(['y', 'x']);
});

it('leaves rows without rules untouched', function () {
    $row = LegacyRow::of('t', (object) ['id' => 5, 'a' => 'x']);

    expect(RuleBook::empty()->apply($row)->toArray())->toBe($row->toArray());
});

it('does not change the original row', function () {
    $book = rules(['skip' => [], 'fix' => ['t' => [1 => ['a' => ['from' => 'b'], 'b' => null]]]]);
    $row = LegacyRow::of('t', (object) ['id' => 1, 'a' => 'x', 'b' => 'y']);
    $book->apply($row);

    expect([$row->string('a'), $row->string('b')])->toBe(['x', 'y']);
});

it('rejects a fix whose target column the row does not have', function () {
    $book = rules(['skip' => [], 'fix' => ['user_profiles' => [2 => ['avatar_file_pth' => ['from' => 'kedaireka_id'], 'kedaireka_id' => null]]]]);

    expect(fn () => $book->apply(LegacyRow::of('user_profiles', (object) ['id' => 2, 'kedaireka_id' => 'a.png', 'avatar_file_path' => null])))
        ->toThrow(InvalidRule::class, 'user_profiles#2.avatar_file_pth: kolom tujuan tidak ada');
});

it('rejects a fix that targets the id column', function () {
    $book = rules(['skip' => [], 'fix' => ['t' => [1 => ['id' => ['from' => 'a']]]]]);

    expect(fn () => $book->apply(LegacyRow::of('t', (object) ['id' => 1, 'a' => '9'])))
        ->toThrow(InvalidRule::class, 't#1.id: kolom id tidak boleh diubah');
});

it('rejects malformed fix specs', function (array $spec) {
    expect(fn () => rules(['skip' => [], 'fix' => ['t' => [1 => ['a' => $spec]]]]))
        ->toThrow(InvalidRule::class, 't#1.a');
})->with([
    'from bukan teks' => [['from' => 5]],
    'kunci lain di samping from' => [['from' => 'b', 'value' => 'x']],
]);

it('rejects a fix keyed by a non-int id', function () {
    expect(fn () => rules(['skip' => [], 'fix' => ['t' => ['x' => ['a' => null]]]]))
        ->toThrow(InvalidRule::class, 't#?.*');
});

it('reports why a row is skipped', function () {
    expect(rules(['skip' => ['users' => [31 => 'akun uji v1']], 'fix' => []])->skipReason('users', 31))->toBe('akun uji v1')
        ->and(RuleBook::empty()->skipReason('users', 31))->toBeNull();
});

it('rejects literal values so the rule file never carries personal data', function () {
    $build = fn () => rules(['skip' => [], 'fix' => ['user_profiles' => [2 => ['nomor_telepon' => '0812']]]]);

    expect($build)->toThrow(InvalidRule::class, 'user_profiles#2.nomor_telepon');
    try {
        $build();
    } catch (InvalidRule $e) {
        expect($e->getMessage())->not->toContain('0812');
    }
});

it('rejects a fix that reads a column the row does not have', function () {
    $book = rules(['skip' => [], 'fix' => ['t' => [1 => ['a' => ['from' => 'zzz']]]]]);

    expect(fn () => $book->apply(LegacyRow::of('t', (object) ['id' => 1, 'a' => 'x'])))->toThrow(InvalidRule::class, 't#1.zzz');
});

it('rejects a malformed rule file', function () {
    expect(fn () => rules(['skip' => 'x', 'fix' => []]))->toThrow(InvalidRule::class);
});
