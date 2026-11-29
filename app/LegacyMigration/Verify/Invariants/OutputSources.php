<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use App\LegacyMigration\Verify\VerifyContext;
use Illuminate\Support\Facades\DB;

/**
 * Asal v1 satu luaran hasil migrasi: kunci tanpa kolom sumber menurut mapper tabelnya, dan apakah langkah luaran
 * melaporkan invalid_value untuk barisnya. Dicocokkan per (tabel, id), detail temuan tidak pernah dibaca.
 */
final class OutputSources
{
    /** @var array<string, list<string>> tabel luaran v1 => kunci tanpa sumber */
    private array $unsourced = [];

    /** @var array<string, array<int, true>> tabel luaran v1 => id baris ber-invalid_value */
    private array $invalid = [];

    public function __construct(VerifyContext $c)
    {
        foreach ((new MigrateResearchOutputs)->mappers() as $mapper) {
            $table = $mapper->table();
            $this->unsourced[$table] = $mapper->unsourcedKeys();
            $this->invalid[$table] = $c->migrate->findingIds(MigrateResearchOutputs::NAME, $table, [FindingCode::InvalidValue]);
        }
    }

    /**
     * Luaran tanpa baris asal di legacy_id_maps tidak punya kunci tanpa sumber maupun temuan invalid_value.
     *
     * @return array{unsourced: list<string>, invalid: bool}
     */
    public function of(int $outputId): array
    {
        $raw = DB::table('legacy_id_maps')->where('target_table', 'research_outputs')->where('target_id', $outputId)->first(['source_table', 'source_id']);
        if ($raw === null) {
            return ['unsourced' => [], 'invalid' => false];
        }
        $map = LegacyRow::of('legacy_id_maps', $raw);
        $table = $map->string('source_table');

        return ['unsourced' => $this->unsourced[$table] ?? [], 'invalid' => isset($this->invalid[$table][$map->int('source_id')])];
    }
}
