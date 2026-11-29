<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\DB;

/**
 * Asal v1 satu luaran hasil migrasi: kunci tanpa kolom sumber menurut mapper tabelnya, dan kunci metadata yang kolom
 * sumbernya dilaporkan invalid_value oleh langkah luaran. Dicocokkan per (tabel, id, kolom) lewat kolom terstruktur
 * temuan (B37), detail temuan tidak pernah dibaca.
 */
final class OutputSources
{
    /** @var array<string, list<string>> tabel luaran v1 => kunci tanpa sumber */
    private array $unsourced = [];

    /** @var array<string, array<string, list<string>>> tabel luaran v1 => kolom v1 => kunci metadata yang bersumber darinya */
    private array $keysOfColumns = [];

    /** @var array<string, array<int, array<string, true>>> tabel luaran v1 => id baris => kolom v1 ber-invalid_value */
    private array $invalid = [];

    public function __construct(VerifyContext $c)
    {
        foreach ((new MigrateResearchOutputs)->mappers() as $mapper) {
            $table = $mapper->table();
            $this->unsourced[$table] = $mapper->unsourcedKeys();
            foreach ($mapper->sourceColumns() as $key => $column) {
                $this->keysOfColumns[$table][$column][] = $key;
            }
            $this->invalid[$table] = $c->migrate->findingColumns(MigrateResearchOutputs::NAME, $table, [FindingCode::InvalidValue]);
        }
    }

    /**
     * Luaran tanpa baris asal di legacy_id_maps tidak punya kunci tanpa sumber maupun kunci bertemuan.
     *
     * @return array{unsourced: list<string>, invalid: list<string>} invalid = kunci metadata yang kolom sumbernya bertemuan
     */
    public function of(int $outputId): array
    {
        $raw = DB::table('legacy_id_maps')->where('target_table', 'research_outputs')->where('target_id', $outputId)->first(['source_table', 'source_id']);
        if ($raw === null) {
            return ['unsourced' => [], 'invalid' => []];
        }
        $map = LegacyRow::of('legacy_id_maps', $raw);
        $table = $map->string('source_table');
        $columns = array_keys($this->invalid[$table][$map->int('source_id')] ?? []);
        $keys = array_merge(...array_map(fn (string $column): array => $this->keysOfColumns[$table][$column] ?? [], $columns));

        return ['unsourced' => $this->unsourced[$table] ?? [], 'invalid' => $keys];
    }
}
