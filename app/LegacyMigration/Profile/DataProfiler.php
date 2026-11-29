<?php

namespace App\LegacyMigration\Profile;

use App\LegacyMigration\Exceptions\InvalidLegacyValue;
use App\LegacyMigration\LegacySource;
use App\LegacyMigration\LegacyTables;
use App\LegacyMigration\Profile\Checks\ActiveSubmissionConflicts;
use App\LegacyMigration\Profile\Checks\DuplicateEmails;
use App\LegacyMigration\Profile\Checks\InvalidEmails;
use App\LegacyMigration\Profile\Checks\NidnQuality;
use App\LegacyMigration\Profile\Checks\OrphanReferences;
use App\LegacyMigration\Profile\Checks\ShiftedColumns;
use App\LegacyMigration\Profile\Checks\SubmissionStatuses;
use App\LegacyMigration\Profile\Checks\UsersWithoutProfileOrRole;
use App\LegacyMigration\Report\MigrationReport;

/**
 * Menjalankan semua pemeriksaan kualitas data terhadap sumber v1 (desain §3, §5).
 * Laporan dimulai dengan jumlah baris per tabel, supaya sumber yang terpulihkan
 * sebagian terlihat.
 */
final class DataProfiler
{
    public const STEP = 'profil';

    /** @var list<class-string<ProfileCheck>> */
    public const CHECKS = [
        OrphanReferences::class,
        DuplicateEmails::class,
        InvalidEmails::class,
        UsersWithoutProfileOrRole::class,
        NidnQuality::class,
        ShiftedColumns::class,
        SubmissionStatuses::class,
        ActiveSubmissionConflicts::class,
    ];

    public function __construct(private readonly LegacySource $source) {}

    public function run(): MigrationReport
    {
        $report = new MigrationReport('Laporan profil data v1');

        foreach ($this->source->tables() as $table) {
            if (in_array($table, LegacyTables::TECHNICAL, true)) {
                continue;
            }
            $report->sourceRows($table, $this->source->count($table));
        }

        foreach (self::CHECKS as $check) {
            // Sel kotor di luar ProfileRows::each tidak boleh menghentikan pemeriksaan lain.
            try {
                (new $check)->run($this->source, $report);
            } catch (InvalidLegacyValue $e) {
                $report->add(ProfileRows::invalidValue($e));
            }
        }

        return $report;
    }
}
