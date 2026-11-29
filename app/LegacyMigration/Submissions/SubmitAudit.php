<?php

namespace App\LegacyMigration\Submissions;

use App\Actions\FormSubmission\SubmitFormSubmission;
use App\Models\FormSubmission;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use Carbon\CarbonImmutable;

/**
 * W7/W149 — tanggal dan tahun pengajuan dibaca dari entri audit submit pertama (FirstSubmitAt). Pengajuan v1 terkirim
 * mendapat satu entri berbentuk sama dengan yang dicatat SubmitFormSubmission lewat AuditTrail, tetapi ditulis lewat
 * DB::table (ADR 0020 butir 2). properties hanya memuat id v1 sebagai penanda.
 */
final class SubmitAudit
{
    /**
     * @return array{log_name: string, description: string, subject_type: string, subject_id: int, causer_type: string, causer_id: int, properties: string, created_at: CarbonImmutable, updated_at: CarbonImmutable}
     */
    public static function row(int $submissionId, int $userId, int $legacyId, CarbonImmutable $at): array
    {
        return [
            'log_name' => AuditTrail::LOG_NAME, 'description' => SubmitFormSubmission::AUDIT_DESCRIPTION,
            'subject_type' => (new FormSubmission)->getMorphClass(), 'subject_id' => $submissionId,
            'causer_type' => (new User)->getMorphClass(), 'causer_id' => $userId,
            'properties' => json_encode(['legacy_id' => $legacyId], JSON_THROW_ON_ERROR), 'created_at' => $at, 'updated_at' => $at,
        ];
    }
}
