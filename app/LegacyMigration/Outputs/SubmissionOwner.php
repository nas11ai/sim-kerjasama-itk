<?php

namespace App\LegacyMigration\Outputs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pengusul dan waktu ubah pengajuan v2 tempat sebuah luaran bernaung.
 */
final readonly class SubmissionOwner
{
    public function __construct(
        public int $submissionId,
        public int $createdBy,
        public ?CarbonImmutable $updatedAt,
    ) {}

    /**
     * @param  list<int>  $submissionIds
     * @return array<int, self> id pengajuan v2 => pemilik; pengajuan tanpa pengusul tidak ikut
     */
    public static function load(array $submissionIds): array
    {
        $owners = [];
        foreach (DB::table('form_submissions')->whereIn('id', $submissionIds)->get(['id', 'submitted_by', 'updated_at']) as $row) {
            if (!is_int($row->id) || !is_int($row->submitted_by)) {
                continue;
            }
            $updated = is_string($row->updated_at) ? CarbonImmutable::parse($row->updated_at) : null;
            $owners[$row->id] = new self($row->id, $row->submitted_by, $updated);
        }

        return $owners;
    }
}
