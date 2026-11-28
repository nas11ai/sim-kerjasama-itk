<?php

use App\LegacyMigration\Reviews\ResponseGroups;
use Carbon\CarbonImmutable;

it('supersedes older versions with the next one', function () {
    $at = static fn (string $time): CarbonImmutable => CarbonImmutable::parse($time, 'UTC');

    $groups = ResponseGroups::split([
        20 => ['number' => 2, 'first' => $at('2024-03-01 00:00:00'), 'last' => $at('2024-03-02 00:00:00')],
        10 => ['number' => 1, 'first' => $at('2024-01-01 00:00:00'), 'last' => $at('2024-01-05 00:00:00')],
    ]);

    expect(array_column($groups, 'version'))->toBe([10, 20])
        ->and($groups[0]['created']->toDateTimeString())->toBe('2024-01-01 00:00:00')
        ->and($groups[0]['submitted']->toDateTimeString())->toBe('2024-01-05 00:00:00')
        ->and($groups[0]['superseded']?->toDateTimeString())->toBe('2024-03-01 00:00:00')
        ->and($groups[1]['superseded'])->toBeNull();
});
