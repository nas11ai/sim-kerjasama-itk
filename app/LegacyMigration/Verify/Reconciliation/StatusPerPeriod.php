<?php

namespace App\LegacyMigration\Verify\Reconciliation;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Steps\MigrateSubmissions;
use App\LegacyMigration\Verify\CountPairs;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use App\States\Submission\Approved;
use App\States\Submission\Draft;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Rejected;
use App\States\Submission\Resubmitted;
use App\States\Submission\Submitted;
use App\States\Submission\UnderReview;

/**
 * Desain §6.7 — distribusi status per periode v1 sama dengan v2, menurut tabel §6.4 dihitung dari v1 mentah.
 * Submitted dan UnderReview digabung karena v1 hanya mengenal Menunggu Persetujuan.
 */
final class StatusPerPeriod implements VerifyCheck
{
    public const NAME = 'rekonsiliasi-status';

    private const WAITING = 'submitted/under_review';

    private const APPROVED = 'Disetujui';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $parents = MigratedParents::load();
        $v1 = $this->v1Buckets($c, $parents);
        $v2 = [];
        foreach ($parents as $parent) {
            $bucket = in_array($parent['status'], [Submitted::$name, UnderReview::$name], true) ? self::WAITING : $parent['status'];
            $v2[$parent['period']][$bucket] = ($v2[$parent['period']][$bucket] ?? 0) + 1;
        }

        $periods = array_keys($v1 + $v2);
        sort($periods);
        foreach ($periods as $period) {
            $this->comparePeriod($c, $period, $v1[$period] ?? [], $v2[$period] ?? []);
        }
    }

    /**
     * @param  array<string, int>  $v1  kelompok status => jumlah
     * @param  array<string, int>  $v2  kelompok status => jumlah
     */
    private function comparePeriod(VerifyContext $c, int $period, array $v1, array $v2): void
    {
        $buckets = array_keys($v1 + $v2);
        sort($buckets);
        foreach ($buckets as $bucket) {
            [$before, $after] = [$v1[$bucket] ?? 0, $v2[$bucket] ?? 0];
            if ($before !== $after) {
                $c->report->add(new Finding(self::NAME, FindingCode::UnexplainedDifference, 'submission_periods', $period, "status {$bucket}: v1 {$before}, v2 {$after}"));
            }
        }
    }

    /**
     * Pengajuan v1 yang dilewati laporan migrasi (temuan lewati dan tidak ada di v2) tidak dihitung.
     *
     * @param  array<int, array{id: int, period: int, status: string}>  $parents
     * @return array<int, array<string, int>> id periode v1 => kelompok status => jumlah
     */
    private function v1Buckets(VerifyContext $c, array $parents): array
    {
        $names = self::statusNames($c);
        $skipped = $c->migrate->findingIds(MigrateSubmissions::NAME, 'submissions', CountPairs::SKIP_CODES);
        $buckets = [];
        // Sesudah `fix` berkas aturan, sama dengan langkah pengajuan (B37); baris utuh karena `from` boleh menunjuk kolom mana pun.
        foreach ($c->source->table('submissions')->orderBy('id')->get() as $raw) {
            $row = $c->rules->apply(LegacyRow::of('submissions', $raw));
            if (isset($skipped[$row->id()]) && !isset($parents[$row->id()])) {
                continue;
            }
            $bucket = self::v1Bucket($names[$row->nullableInt('submission_status_id') ?? 0] ?? '', $row->bool('is_submitted'));
            $period = $row->nullableInt('submission_period_id') ?? 0;
            $buckets[$period][$bucket] = 1 + ($buckets[$period][$bucket] ?? 0);
        }

        return $buckets;
    }

    /**
     * @return array<int, string> id status v1 => nama
     */
    private static function statusNames(VerifyContext $c): array
    {
        $names = [];
        foreach ($c->source->table('submission_statuses')->get(['id', 'nama']) as $raw) {
            $status = LegacyRow::of('submission_statuses', $raw);
            $names[$status->id()] = trim($status->nullableString('nama') ?? '');
        }

        return $names;
    }

    /**
     * Keputusan builder: Disetujui menang atas is_submitted; selain itu is_submitted = 0 berarti draf.
     */
    private static function v1Bucket(string $name, bool $sent): string
    {
        if ($name === self::APPROVED) {
            return Approved::$name;
        }
        if (!$sent) {
            return Draft::$name;
        }

        return [
            'Menunggu Persetujuan' => self::WAITING, 'Sedang Direvisi' => NeedsRevision::$name,
            'Telah Direvisi' => Resubmitted::$name, 'Ditolak' => Rejected::$name,
        ][$name] ?? 'tidak dikenal';
    }
}
