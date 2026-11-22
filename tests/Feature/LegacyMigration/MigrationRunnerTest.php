<?php

use App\LegacyMigration\Exceptions\TargetNotEmpty;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\MigrationRunner;
use App\LegacyMigration\Step;
use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('runs steps in order and stops after --until', function () {
    $ran = [];
    $steps = [fakeStep('satu', $ran), fakeStep('dua', $ran), fakeStep('tiga', $ran)];
    app(MigrationRunner::class)->run($steps, legacyContext(), until: 'dua');
    expect($ran)->toBe(['satu', 'dua']);
});

it('refuses a target that already holds migrated rows', function () {
    app(IdMap::class)->record('users', 1, 'users', 1);
    expect(fn () => app(MigrationRunner::class)->run([], legacyContext()))->toThrow(TargetNotEmpty::class);
});

it('refuses a target that already holds submissions', function () {
    FormSubmission::factory()->create();
    expect(fn () => app(MigrationRunner::class)->run([], legacyContext()))->toThrow(TargetNotEmpty::class);
});

it('rolls back the failing step and records the failure', function () {
    $step = new class implements Step
    {
        public function name(): string
        {
            return 'rusak';
        }

        public function run(MigrationContext $context): void
        {
            $context->ids->record('users', 1, 'users', 1);
            throw new RuntimeException('boom');
        }
    };
    $context = legacyContext();
    expect(fn () => app(MigrationRunner::class)->run([$step], $context))->toThrow(RuntimeException::class, 'boom');
    expect(DB::table('legacy_id_maps')->count())->toBe(0)
        ->and($context->report->toMarkdown())->toContain('rusak');
});

it('fires no model events while a step runs', function () {
    $fired = false;
    User::created(function () use (&$fired) {
        $fired = true;
    });
    $step = new class implements Step
    {
        public function name(): string
        {
            return 'user';
        }

        public function run(MigrationContext $context): void
        {
            User::factory()->create();
        }
    };
    app(MigrationRunner::class)->run([$step], legacyContext());
    expect($fired)->toBeFalse();
});
