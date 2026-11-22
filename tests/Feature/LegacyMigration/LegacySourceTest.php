<?php

use App\LegacyMigration\LegacySource;

it('reads legacy tables through the legacy connection', function () {
    legacyFixture('users');
    legacyInsert('users', [['id' => 1, 'email' => 'a@itk.ac.id', 'password' => 'x']]);

    $source = app(LegacySource::class);

    expect($source->count('users'))->toBe(1)
        ->and($source->tables())->toBe(['users'])
        ->and($source->columns('users'))->toContain('email', 'role_id');
});
