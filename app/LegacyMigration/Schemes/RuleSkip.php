<?php

namespace App\LegacyMigration\Schemes;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;

/**
 * Baris yang dilewati berkas aturan: dicatat sebagai temuan, lalu pemanggil melompatinya.
 */
final class RuleSkip
{
    public static function applies(MigrationContext $context, string $step, LegacyRow $row): bool
    {
        $reason = $context->rules->skipReason($row->table(), $row->id());
        if ($reason === null) {
            return false;
        }
        $context->report->add(new Finding($step, FindingCode::SkippedByRule, $row->table(), $row->id(), $reason));

        return true;
    }
}
