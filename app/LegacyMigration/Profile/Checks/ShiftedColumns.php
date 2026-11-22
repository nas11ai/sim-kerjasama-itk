<?php

namespace App\LegacyMigration\Profile\Checks;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\Profile\DataProfiler;
use App\LegacyMigration\Profile\ProfileCheck;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

/**
 * Kolom identitas profil yang berisi nama berkas: tanda isian kolom bergeser di v1.
 */
final class ShiftedColumns implements ProfileCheck
{
    private const COLUMNS = ['sinta_id', 'scopus_id', 'google_scholar_id', 'kedaireka_id', 'niph', 'nip', 'nidn', 'pangkat'];

    private const FILE_NAME = '/\.(png|jpe?g|gif|pdf|docx?|pptx?|xlsx?)$/i';

    public function run(LegacySource $source, MigrationReport $report): void
    {
        foreach ($source->table('user_profiles')->select(['id', ...self::COLUMNS])->orderBy('id')->get() as $row) {
            $profile = LegacyRow::of('user_profiles', $row);
            foreach (self::COLUMNS as $column) {
                $value = trim($profile->nullableString($column) ?? '');
                if (preg_match(self::FILE_NAME, $value) !== 1) {
                    continue;
                }
                $report->add(new Finding(DataProfiler::STEP, FindingCode::ShiftedColumn, 'user_profiles', $profile->id(), "{$column} berisi nama file"));
            }
        }
    }
}
