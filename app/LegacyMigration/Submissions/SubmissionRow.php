<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\FormsV1\FormV1;
use App\LegacyMigration\LegacyRow;
use Carbon\CarbonImmutable;

/**
 * Baris `form_submissions` dari satu pengajuan v1 dalam keadaan akhirnya.
 */
final class SubmissionRow
{
    /** Wizard v2 berhenti di Tinjau & Kirim (langkah 6) untuk draf, langkah 7 untuk yang terkirim. */
    private const STEP_SENT = 7;

    private const STEP_DRAFT = 6;

    /**
     * @param  array{period: int, scheme: int, user: int}  $refs
     * @param  array{status: string, is_submitted: bool, derived: bool}  $status
     * @return array<string, int|string|bool|CarbonImmutable|null>
     */
    public static function of(LegacyRow $row, FormV1 $form, array $refs, array $status): array
    {
        $sent = $status['is_submitted'];

        return [
            'form_id' => $form->formId, 'form_phase_detail_id' => $form->submitStepId, 'submission_period_id' => $refs['period'],
            'scheme_id' => $refs['scheme'], 'trl_id' => null, 'submitted_by' => $refs['user'], 'status' => $status['status'], 'is_submitted' => $sent,
            'last_completed_step' => $sent ? self::STEP_SENT : self::STEP_DRAFT,
            'title' => trim($row->nullableString('judul_penelitian') ?? '') ?: null, 'legacy_id' => $row->id(),
            // BR-FE-35 — label terkirim hanya untuk pengajuan yang sudah dikirim.
            'submitted_field_labels' => $sent ? json_encode($form->labels, JSON_THROW_ON_ERROR) : null,
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }
}
