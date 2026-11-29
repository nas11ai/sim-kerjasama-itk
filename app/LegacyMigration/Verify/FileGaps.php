<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ada tidaknya file v1 yang tidak tersalin (legacy_files bukan copied) untuk satu sumber, termasuk file di
 * tabel anaknya yang dibaca dari v1. Dipakai invarian untuk membedakan "file v1 hilang" dari isian yang memang kosong.
 */
final readonly class FileGaps
{
    public function __construct(private LegacySource $source) {}

    /**
     * File proposal pengajuan v1 itu sendiri, atau submission_additional_files miliknya.
     */
    public function forSubmission(int $legacyId): bool
    {
        return $this->forRow('submissions', $legacyId, 'submission_additional_files', 'submission_id');
    }

    /**
     * File di kolom baris $table#$id sendiri, atau di $childTable yang $parentColumn-nya menunjuk baris itu.
     */
    public function forRow(string $table, int $id, ?string $childTable = null, ?string $parentColumn = null): bool
    {
        $children = $childTable === null || $parentColumn === null ? [] : $this->childIds($childTable, $parentColumn, $id);

        return DB::table('legacy_files')
            ->where('status', '!=', 'copied')
            ->where(static fn (Builder $q) => $q
                ->where(static fn (Builder $own) => $own->where('source_table', $table)->where('source_id', $id))
                ->orWhere(static fn (Builder $child) => $child->where('source_table', $childTable ?? '')->whereIn('source_id', $children)))
            ->exists();
    }

    /**
     * @return list<int>
     */
    private function childIds(string $childTable, string $parentColumn, int $id): array
    {
        $ids = [];
        foreach ($this->source->table($childTable)->where($parentColumn, $id)->get(['id']) as $raw) {
            $ids[] = LegacyRow::of($childTable, $raw)->id();
        }

        return $ids;
    }
}
