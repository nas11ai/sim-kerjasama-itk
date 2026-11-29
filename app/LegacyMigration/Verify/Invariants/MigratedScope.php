<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\Models\FormSubmission;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pengajuan yang diperiksa invarian: induk ber-legacy_id dan laporan anak yang induknya ber-legacy_id.
 * Pengajuan yang lahir di v2 tidak pernah ikut.
 */
final class MigratedScope
{
    public const CHUNK = 500;

    /** Status yang masih berjalan; selebihnya (approved, rejected, withdrawn) sudah diputus. */
    public const RUNNING = ['draft', 'submitted', 'under_review', 'needs_revision', 'resubmitted'];

    /**
     * @return Builder<FormSubmission>
     */
    public static function parents(): Builder
    {
        return FormSubmission::query()->whereNotNull('legacy_id')->whereNull('parent_submission_id');
    }

    /**
     * @return Builder<FormSubmission>
     */
    public static function children(): Builder
    {
        return FormSubmission::query()->whereHas('parent', static fn (Builder $parent) => $parent->whereNotNull('legacy_id'));
    }

    /**
     * @return Builder<FormSubmission>
     */
    public static function all(): Builder
    {
        return FormSubmission::query()->where(static fn (Builder $q) => $q
            ->whereNotNull('legacy_id')
            ->orWhereHas('parent', static fn (Builder $parent) => $parent->whereNotNull('legacy_id')));
    }

    public static function statusOf(FormSubmission $submission): string
    {
        return $submission->status?->key() ?? 'tanpa status';
    }
}
