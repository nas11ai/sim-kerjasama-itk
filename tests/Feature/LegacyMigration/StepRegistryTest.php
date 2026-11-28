<?php

use App\LegacyMigration\Step;
use App\LegacyMigration\StepRegistry;

it('lists the identity steps in FK order with unique names', function () {
    $names = array_map(fn (Step $step): string => $step->name(), app(StepRegistry::class)->steps());

    expect($names)->toBe(['organisasi', 'komponen-rab', 'skema', 'pengguna', 'profil', 'reviewer'])
        ->and(array_unique($names))->toBe($names);
});
