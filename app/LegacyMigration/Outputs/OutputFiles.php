<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\Files\DocumentRule;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use Illuminate\Support\Facades\DB;

/**
 * Menyalin file bukti satu baris v1 dan menulis research_output_files; file yang tidak tersalin tidak membuat baris
 * (laporannya sudah dicatat LegacyFiles).
 */
final class OutputFiles
{
    private readonly DocumentRule $rule;

    public function __construct(
        private readonly MigrationContext $context,
        private readonly string $label,
    ) {
        $this->rule = new DocumentRule;
    }

    public function attach(LegacyRow $fileRow, string $column, int $outputId, int $n): bool
    {
        $file = $this->context->files->importFile(MigrateResearchOutputs::NAME, $fileRow, $column, $this->rule);
        if ($file === null) {
            return false;
        }
        $name = "Bukti {$this->label} {$n}".($file->extension === '' ? '' : ".{$file->extension}");
        DB::table('research_output_files')->insert([
            'research_output_id' => $outputId,
            'file_path' => $file->path,
            'original_name' => $name,
            'size' => $file->bytes,
            'created_at' => $fileRow->utcDateTime('created_at'),
            'updated_at' => $fileRow->utcDateTime('updated_at'),
        ]);

        return true;
    }
}
