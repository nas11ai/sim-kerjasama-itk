<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Outputs\Mappers\IntellectualPropertyMapper;
use App\LegacyMigration\Outputs\Mappers\PrototypeMapper;
use App\LegacyMigration\Verify\FileGaps;
use Illuminate\Support\Facades\DB;

/**
 * Sebab luaran hasil migrasi tidak punya file bukti: file v1-nya ada tetapi tidak tersalin, atau v1 memang tidak
 * menyimpan file. Baris v1 asal dibaca dari legacy_id_maps; tabel file anak HKI dan prototipe dari mapper-nya.
 */
final class OutputFileReasons
{
    /** @var array<string, array{string, string}> tabel luaran v1 => [tabel file anak, kolom induk] */
    private array $children = [];

    public function __construct(private readonly FileGaps $gaps)
    {
        foreach ([new IntellectualPropertyMapper, new PrototypeMapper] as $mapper) {
            $this->children[$mapper->table()] = [$mapper->fileTable(), $mapper->fileParentColumn()];
        }
    }

    public function of(int $outputId): string
    {
        $raw = DB::table('legacy_id_maps')->where('target_table', 'research_outputs')->where('target_id', $outputId)->first(['source_table', 'source_id']);
        if ($raw === null) {
            return 'v1 tanpa file';
        }
        $map = LegacyRow::of('legacy_id_maps', $raw);
        $table = $map->string('source_table');
        [$childTable, $parentColumn] = $this->children[$table] ?? [null, null];

        return $this->gaps->forRow($table, $map->int('source_id'), $childTable, $parentColumn) ? 'file v1 tidak tersalin' : 'v1 tanpa file';
    }
}
