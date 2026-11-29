<?php

use App\Models\FormSubmission;
use App\Models\Scheme;
use App\Models\SubmissionPeriod;
use App\States\Submission\Approved;
use Illuminate\Database\UniqueConstraintViolationException;

// BR-SM-01 + ADR 0020 butir 4: baris v1 (legacy_id terisi) tidak saling
// menghalangi di index, tetapi baris baru tetap kena aturan penuh.

/**
 * Dua pengajuan approved, terkirim, satu peneliti dan satu periode.
 *
 * @param  array{int|null, int|null}  $legacyIds
 * @return array{int, int}
 */
function twoActiveSubmissions(array $legacyIds, string $schemes = 'same'): array
{
    $owner = verifiedResearcher();
    $period = SubmissionPeriod::factory()->create();
    $first = Scheme::factory()->create();
    $second = $schemes === 'same' ? $first : Scheme::factory()->create();
    $ids = [];

    foreach ([$first, $second] as $i => $scheme) {
        $ids[] = FormSubmission::factory()->create([
            'submitted_by' => $owner->id,
            'submission_period_id' => $period->id,
            'scheme_id' => $scheme->id,
            'status' => Approved::class,
            'is_submitted' => true,
            'legacy_id' => $legacyIds[$i],
        ])->id;
    }

    return [$ids[0], $ids[1]];
}

it('lets migrated active submissions share researcher, period, and scheme', function () {
    [$a, $b] = twoActiveSubmissions(legacyIds: [1016, 1017]);

    expect(FormSubmission::whereIn('id', [$a, $b])->count())->toBe(2);
});

it('still refuses two new active submissions for the same researcher, period, and scheme', function () {
    expect(fn () => twoActiveSubmissions(legacyIds: [null, null]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps legacy ids unique', function () {
    expect(fn () => twoActiveSubmissions(legacyIds: [7, 7], schemes: 'different'))
        ->toThrow(UniqueConstraintViolationException::class);
});
