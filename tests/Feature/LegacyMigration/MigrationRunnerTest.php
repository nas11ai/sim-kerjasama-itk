<?php

use App\LegacyMigration\Exceptions\DuplicateStepName;
use App\LegacyMigration\Exceptions\MissingMapping;
use App\LegacyMigration\Exceptions\TargetNotEmpty;
use App\LegacyMigration\Exceptions\UnknownStep;
use App\LegacyMigration\FailureDescription;
use App\LegacyMigration\IdMap;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\MigrationRunner;
use App\LegacyMigration\Step;
use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('runs steps in order and stops after --until', function () {
    $ran = [];
    $steps = [fakeStep('satu', $ran), fakeStep('dua', $ran), fakeStep('tiga', $ran)];
    app(MigrationRunner::class)->run($steps, legacyContext(), until: 'dua');
    expect($ran)->toBe(['satu', 'dua']);
});

it('refuses a target that already holds migrated rows', function () {
    app(IdMap::class)->record('users', 1, 'users', 1);
    $context = legacyContext();
    expect(fn () => app(MigrationRunner::class)->run([], $context))->toThrow(TargetNotEmpty::class)
        ->and($context->report->toMarkdown())->toContain('- persiapan: '.TargetNotEmpty::class);
});

it('records an unknown --until as a preparation failure', function () {
    $ran = [];
    $context = legacyContext();
    expect(fn () => app(MigrationRunner::class)->run([fakeStep('satu', $ran)], $context, until: 'salah'))
        ->toThrow(UnknownStep::class)
        ->and($ran)->toBe([])
        ->and($context->report->toMarkdown())->toContain('- persiapan: '.UnknownStep::class.': Langkah tidak dikenal: salah');
});

it('records a target without migrated tables as a preparation failure', function () {
    Schema::drop('legacy_id_maps');
    $context = legacyContext();

    expect(fn () => app(MigrationRunner::class)->run([], $context))->toThrow(QueryException::class)
        ->and($context->report->toMarkdown())->toContain('- persiapan: '.QueryException::class.' (SQLSTATE 42P01)');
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

it('never writes bound values from a database error into the report', function () {
    $secret = 'rahasia@itk.ac.id';
    $step = new class($secret) implements Step
    {
        public function __construct(private readonly string $secret) {}

        public function name(): string
        {
            return 'basis-data';
        }

        public function run(MigrationContext $context): void
        {
            $pdo = new PDOException("SQLSTATE[23505]: Unique violation: Key (email)=({$this->secret}) already exists");
            $pdo->errorInfo = ['23505', 7, "Key (email)=({$this->secret})"];

            throw new QueryException('pgsql', 'insert into users (email) values (?)', [$this->secret], $pdo);
        }
    };
    $context = legacyContext();

    expect(fn () => app(MigrationRunner::class)->run([$step], $context))->toThrow(QueryException::class);

    $markdown = $context->report->toMarkdown();
    $json = $context->report->toJson();
    expect($markdown)->not->toContain($secret)->not->toContain('insert into')
        ->and($json)->not->toContain($secret)
        ->and($markdown)->toContain(QueryException::class)->toContain('23505');
});

it('keeps the message of its own value-free exceptions only', function () {
    expect(FailureDescription::of(TargetNotEmpty::because('legacy_id_maps')))->toContain('legacy_id_maps sudah berisi baris')
        ->and(FailureDescription::of(new RuntimeException('rahasia@itk.ac.id')))->toBe(RuntimeException::class);
});

it('refuses two steps with the same name before running any', function () {
    $ran = [];
    $context = legacyContext();

    expect(fn () => app(MigrationRunner::class)->run([fakeStep('a', $ran), fakeStep('a', $ran)], $context))
        ->toThrow(DuplicateStepName::class, 'Nama langkah ganda: a')
        ->and($ran)->toBe([])
        ->and($context->report->toMarkdown())->toContain('- persiapan: '.DuplicateStepName::class);
});

it('names the failing line inside app/LegacyMigration', function () {
    expect(FailureDescription::of(MissingMapping::for('users', 1, 'users')))
        ->toMatch('/ di app\/LegacyMigration\/[A-Za-z\/]+\.php:\d+$/');
});

it('adds no location when no frame lies inside app/LegacyMigration', function () {
    expect(FailureDescription::of(new RuntimeException('x')))->toBe(RuntimeException::class);
});
