<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Steps\MigrateActivityLogs;
use App\LegacyMigration\Steps\MigrateAnnouncements;
use App\LegacyMigration\Steps\MigrateBudgetComponents;
use App\LegacyMigration\Steps\MigrateBudgetLines;
use App\LegacyMigration\Steps\MigrateFormsV1;
use App\LegacyMigration\Steps\MigrateMonevEvaluations;
use App\LegacyMigration\Steps\MigrateMonevReports;
use App\LegacyMigration\Steps\MigrateMonevScores;
use App\LegacyMigration\Steps\MigrateOperatorFollowUps;
use App\LegacyMigration\Steps\MigrateOrganizations;
use App\LegacyMigration\Steps\MigratePartners;
use App\LegacyMigration\Steps\MigratePeriods;
use App\LegacyMigration\Steps\MigrateProfiles;
use App\LegacyMigration\Steps\MigrateProposalEvaluations;
use App\LegacyMigration\Steps\MigrateResearchMembers;
use App\LegacyMigration\Steps\MigrateResearchOutputs;
use App\LegacyMigration\Steps\MigrateReviewers;
use App\LegacyMigration\Steps\MigrateReviewRounds;
use App\LegacyMigration\Steps\MigrateReviews;
use App\LegacyMigration\Steps\MigrateRevisions;
use App\LegacyMigration\Steps\MigrateSchemeCatalog;
use App\LegacyMigration\Steps\MigrateStudentMembers;
use App\LegacyMigration\Steps\MigrateSubmissions;
use App\LegacyMigration\Steps\MigrateTargetOutputs;
use App\LegacyMigration\Steps\MigrateUsers;

/**
 * Langkah menurut urutan dependensi FK; di-resolve dari container (SchemeLimits dan PeriodDates di-bind dari database/legacy).
 */
final class StepRegistry
{
    /**
     * @return list<Step>
     */
    public function steps(): array
    {
        return [
            app(MigrateOrganizations::class),
            app(MigrateBudgetComponents::class),
            app(MigrateSchemeCatalog::class),
            app(MigrateUsers::class),
            app(MigrateProfiles::class),
            app(MigrateReviewers::class),
            app(MigrateFormsV1::class),
            app(MigratePeriods::class),
            app(MigrateSubmissions::class),
            app(MigrateResearchMembers::class),
            app(MigrateStudentMembers::class),
            app(MigratePartners::class),
            app(MigrateBudgetLines::class),
            app(MigrateTargetOutputs::class),
            app(MigrateProposalEvaluations::class),
            app(MigrateMonevEvaluations::class),
            app(MigrateReviews::class),
            app(MigrateRevisions::class),
            app(MigrateReviewRounds::class),
            app(MigrateMonevReports::class),
            app(MigrateMonevScores::class),
            app(MigrateResearchOutputs::class),
            app(MigrateAnnouncements::class),
            app(MigrateActivityLogs::class),
            app(MigrateOperatorFollowUps::class),
        ];
    }
}
