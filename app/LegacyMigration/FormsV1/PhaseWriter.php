<?php

namespace App\LegacyMigration\FormsV1;

use App\Enums\DeadlineType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menulis satu tahap aktif dengan versi 1 yang sudah terbit (BR-FE-28), tanpa Action atau event.
 */
final class PhaseWriter
{
    /**
     * @param  list<array{access: int, phaseType: string, review: bool, kind: DeadlineType, cycle: ?int}>  $steps
     * @return array{phase: int, version: int, steps: list<int>}
     */
    public function phase(string $title, array $steps, CarbonImmutable $at): array
    {
        $phaseId = DB::table('form_phases')->insertGetId([
            'title' => $title,
            'description' => FormWriter::DESCRIPTION,
            'is_active' => true,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        $versionId = DB::table('form_phase_versions')->insertGetId([
            'form_phase_id' => $phaseId,
            'number' => 1,
            'published_by' => null,
            'published_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        $stepIds = [];
        foreach ($steps as $index => $step) {
            $stepIds[] = DB::table('form_phase_details')->insertGetId([
                'form_phase_id' => $phaseId,
                'form_phase_version_id' => $versionId,
                'form_access_control_id' => $step['access'],
                'phase_type_id' => FormWriter::referenceId('phase_types', $step['phaseType']),
                'order' => $index + 1,
                'needs_review' => $step['review'],
                'deadline_type' => $step['kind']->value,
                'deadline_cycle' => $step['cycle'],
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        return ['phase' => $phaseId, 'version' => $versionId, 'steps' => $stepIds];
    }
}
