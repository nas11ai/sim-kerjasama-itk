<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Pengajuan v1 yang sudah masuk v2 beserta pengusulnya (sesudah berkas aturan), dibaca sekali per langkah anak
 * (anggota, mahasiswa, mitra, RAB, target luaran).
 */
final class MigratedSubmissions
{
    /**
     * @param  array<int, int>  $leaders  id pengajuan v1 => id profil v1 pengusul
     */
    private function __construct(
        private readonly MigrationContext $context,
        private readonly array $leaders,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $leaders = [];
        foreach ($context->source->table('submissions')->get() as $raw) {
            $original = LegacyRow::of('submissions', $raw);
            // Berkas aturan seperti di langkah pengajuan; temuan lewati sudah dicatat di sana, jadi tidak diulang.
            if ($context->rules->skipReason('submissions', $original->id()) !== null) {
                continue;
            }
            $row = $context->rules->apply($original);
            $profile = $row->nullableInt('user_profile_id');
            if ($profile !== null) {
                $leaders[$row->id()] = $profile;
            }
        }

        return new self($context, $leaders);
    }

    public function find(int $v1SubmissionId): ?int
    {
        return $this->context->ids->find('submissions', $v1SubmissionId, 'form_submissions');
    }

    public function leaderProfile(int $v1SubmissionId): ?int
    {
        return $this->leaders[$v1SubmissionId] ?? null;
    }
}
