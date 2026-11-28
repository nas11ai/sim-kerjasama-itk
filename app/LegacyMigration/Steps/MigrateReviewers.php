<?php

namespace App\LegacyMigration\Steps;

use App\Actions\Identity\AppointReviewer;
use App\LegacyMigration\Exceptions\MissingMapping;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use Illuminate\Support\Facades\DB;

/**
 * Baris reviewer v1 per tahun digabung menjadi satu reviewer v2 per orang (BR-IAM-11). Semua id
 * baris v1 dipetakan ke reviewer itu karena MIG-4 membutuhkannya. Reviewer v1 selalu internal.
 */
final class MigrateReviewers implements Step
{
    public const NAME = 'reviewer';

    private const SOURCE = 'reviewers';

    private const ACTIVE = 'Aktif';

    public function __construct(private readonly RoleWriter $roleWriter) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $activeStatusIds = $this->activeStatusIds($context);
        // Keputusan builder 5 — Reviewer Dokumen/PPK hanya diarsip; v2 tidak punya padanannya.
        $this->readAndArchive($context, 'reviewer_roles');
        $originals = $this->readAndArchive($context, self::SOURCE);

        $people = $this->tenures($context, $originals, $activeStatusIds);
        $created = 0;
        foreach ($people as $profileId => $tenure) {
            $created += $this->migrate($context, $profileId, $tenure) ? 1 : 0;
        }
        $this->roleWriter->flush();
        $context->report->count(new RowCount(self::NAME, self::SOURCE, count($originals), self::SOURCE, $created));
    }

    /**
     * @param  list<LegacyRow>  $originals
     * @param  array<int, true>  $activeStatusIds
     * @return array<int, ReviewerTenure>
     */
    private function tenures(MigrationContext $context, array $originals, array $activeStatusIds): array
    {
        $people = [];
        foreach ($originals as $original) {
            if (RuleSkip::applies($context, self::NAME, $original)) {
                continue;
            }
            $row = $context->rules->apply($original);
            $profileId = $this->profileOf($context, $row);
            if ($profileId === null) {
                $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, self::SOURCE, $row->id(), 'profil tidak terpetakan'));

                continue;
            }
            $people[$profileId] ??= new ReviewerTenure;
            $people[$profileId]->add($row->id(), $this->yearOf($context, $row), $this->isActive($row, $activeStatusIds));
            $people[$profileId]->widen($row->utcDateTime('created_at'), $row->utcDateTime('updated_at'));
        }

        return $people;
    }

    private function migrate(MigrationContext $context, int $profileId, ReviewerTenure $tenure): bool
    {
        $start = $tenure->start();
        if ($start === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, self::SOURCE, $tenure->smallestId(), 'masa tugas tidak dapat diturunkan'));

            return false;
        }
        $userId = $this->userIdOf($profileId);
        $reviewerId = DB::table(self::SOURCE)->insertGetId([
            'user_id' => $userId,
            'reviewer_type' => AppointReviewer::TYPE_INTERNAL,
            'start_date' => $start->format('Y-m-d H:i:s'),
            'end_date' => $tenure->end()?->format('Y-m-d H:i:s'),
            'created_at' => $tenure->createdAt(),
            'updated_at' => $tenure->updatedAt(),
        ]);
        foreach ($tenure->ids() as $legacyId) {
            $context->ids->record(self::SOURCE, $legacyId, self::SOURCE, $reviewerId);
        }
        $this->roleWriter->assign($userId, AppointReviewer::ROLES[AppointReviewer::TYPE_INTERNAL]);

        if ($tenure->isDerived()) {
            $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, self::SOURCE, $tenure->smallestId(), 'masa tugas diturunkan, tanpa baris Aktif bertahun sah'));
        }

        return true;
    }

    private function userIdOf(int $profileId): int
    {
        $profile = DB::table('user_profiles')->where('id', $profileId)->first(['id', 'user_id']);
        if ($profile === null) {
            throw MissingMapping::for('user_profiles', $profileId, 'user_profiles');
        }

        return LegacyRow::of('user_profiles', $profile)->int('user_id');
    }

    private function profileOf(MigrationContext $context, LegacyRow $row): ?int
    {
        $legacyProfileId = $row->nullableInt('user_profile_id');

        return $legacyProfileId === null ? null : $context->ids->find('user_profiles', $legacyProfileId, 'user_profiles');
    }

    private function yearOf(MigrationContext $context, LegacyRow $row): ?int
    {
        $year = trim($row->nullableString('tahun') ?? '');
        if (preg_match('/\A\d{4}\z/', $year) === 1) {
            return (int) $year;
        }
        $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, self::SOURCE, $row->id(), 'tahun tidak sah'));

        return null;
    }

    /**
     * @param  array<int, true>  $activeStatusIds
     */
    private function isActive(LegacyRow $row, array $activeStatusIds): bool
    {
        $statusId = $row->nullableInt('reviewer_status_id');

        return $statusId !== null && isset($activeStatusIds[$statusId]);
    }

    /**
     * Status dibaca dari namanya, bukan dari id.
     *
     * @return array<int, true>
     */
    private function activeStatusIds(MigrationContext $context): array
    {
        $ids = [];
        foreach ($this->readAndArchive($context, 'reviewer_statuses') as $row) {
            if (trim($row->string('nama')) === self::ACTIVE) {
                $ids[$row->id()] = true;
            }
        }

        return $ids;
    }

    /**
     * @return list<LegacyRow>
     */
    private function readAndArchive(MigrationContext $context, string $table): array
    {
        $rows = [];
        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $rows[] = LegacyRow::of($table, $raw);
        }
        $context->archive->archive($table, $rows);

        return $rows;
    }
}
