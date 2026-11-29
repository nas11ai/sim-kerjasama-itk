<?php

use App\Enums\ReviewRoundKind;
use App\LegacyMigration\Reviews\RoundPlan;

it('plans rounds from the final v1 state', function (string $status, bool $notes, array $plan) {
    expect(RoundPlan::for($status, $notes))->toBe($plan);
})->with(function () {
    $assessment = static fn (?string $outcome, bool $finished): array => ['kind' => ReviewRoundKind::Assessment, 'outcome' => $outcome, 'participants' => 'all', 'finished' => $finished];
    $recheck = static fn (?string $outcome, bool $finished): array => ['kind' => ReviewRoundKind::Recheck, 'outcome' => $outcome, 'participants' => 'note_holders', 'finished' => $finished];

    return [
        'approved without notes' => ['approved', false, [$assessment('ready', true)]],
        'rejected without notes' => ['rejected', false, [$assessment('ready', true)]],
        'approved with notes' => ['approved', true, [$assessment('needs_revision', true), $recheck('ready', true)]],
        'rejected with notes' => ['rejected', true, [$assessment('needs_revision', true), $recheck('ready', true)]],
        'needs revision with notes' => ['needs_revision', true, [$assessment('needs_revision', true)]],
        'needs revision without notes' => ['needs_revision', false, [$assessment('needs_revision', true)]],
        'resubmitted with notes' => ['resubmitted', true, [$assessment('needs_revision', true), $recheck(null, false)]],
        'resubmitted without notes' => ['resubmitted', false, [$assessment('needs_revision', true), $recheck('ready', true)]],
        'under review' => ['under_review', true, [$assessment(null, false)]],
        'submitted' => ['submitted', false, [$assessment(null, false)]],
        'draft' => ['draft', false, []],
    ];
});
