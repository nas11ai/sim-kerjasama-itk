<?php

namespace App\LegacyMigration\Reviews;

use App\Actions\FormSubmission\ResubmitFormSubmission;
use App\LegacyMigration\Submissions\SubmitAudit;
use Carbon\CarbonImmutable;

/**
 * Entri audit kirim ulang untuk satu perbaikan proposal v1 (keputusan builder 9): bentuknya sama dengan entri yang
 * dicatat ResubmitFormSubmission, sehingga linimasa peneliti memuatnya. Ditulis lewat DB::table (ADR 0020 butir 2).
 */
final class ResubmitAudit
{
    /**
     * @return array{log_name: string, description: string, subject_type: string, subject_id: int, causer_type: string, causer_id: int, properties: string, created_at: CarbonImmutable, updated_at: CarbonImmutable}
     */
    public static function row(int $submissionId, int $userId, int $legacyId, CarbonImmutable $at): array
    {
        return ['description' => ResubmitFormSubmission::AUDIT_DESCRIPTION] + SubmitAudit::row($submissionId, $userId, $legacyId, $at);
    }
}
