<?php

namespace App\LegacyMigration\Reviews;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * BR-REV-18 — satu pakuan per kohort: versi bernomor terbesar yang punya lembar v1, dipaku sejak lembar pertamanya
 * (keputusan builder 7). Lembar baru yang dibuka reviewer di kohort itu memakai versi yang sama.
 */
final class CohortPins
{
    /** @var array<string, array{cohort: Cohort, version: int, number: int, at: CarbonImmutable}> */
    private array $pins = [];

    public function add(Cohort $cohort, int $versionId, int $number, CarbonImmutable $at): void
    {
        $pin = $this->pins[$cohort->key()] ?? ['cohort' => $cohort, 'version' => $versionId, 'number' => $number, 'at' => $at];
        if ($number > $pin['number']) {
            [$pin['version'], $pin['number']] = [$versionId, $number];
        }
        $pin['at'] = $at->lt($pin['at']) ? $at : $pin['at'];
        $this->pins[$cohort->key()] = $pin;
    }

    public function write(): int
    {
        $rows = [];
        foreach ($this->pins as $pin) {
            $rows[] = [
                'submission_period_id' => $pin['cohort']->periodId, 'form_phase_detail_id' => $pin['cohort']->stepId,
                'review_evaluation_form_id' => $pin['cohort']->formId, 'review_evaluation_form_version_id' => $pin['version'],
                'pinned_at' => $pin['at'], 'created_at' => $pin['at'], 'updated_at' => $pin['at'],
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('evaluation_form_pins')->insert($chunk);
        }

        return count($rows);
    }
}
