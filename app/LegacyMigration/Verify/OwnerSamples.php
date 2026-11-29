<?php

namespace App\LegacyMigration\Verify;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Daftar pengajuan contoh untuk uji pemilik v1 berdampingan v2 (desain §6.7, keputusan builder 10): satu induk per
 * (jenis, status) ber-legacy_id terkecil, lalu satu yang punya luaran, laporan Monev II, dan catatan revisi. Hanya id.
 */
final class OwnerSamples implements VerifyCheck
{
    public const NAME = 'contoh-uji-pemilik';

    private const LIMIT = 25;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $parents = self::parents();
        $extras = self::extras();
        $found = count(array_filter($extras, static fn (array $ids): bool => self::firstUnchosen($parents, $ids, []) !== null));
        $chosen = [];
        // Pasangan dipangkas lebih dulu supaya setiap contoh tambahan yang ada tetap mendapat tempat.
        foreach (array_slice(self::pairs($parents), 0, self::LIMIT - $found) as $parent) {
            $chosen[$parent['id']] = self::detail($parent);
        }
        foreach ($extras as $suffix => $ids) {
            $parent = self::firstUnchosen($parents, $ids, $chosen);
            if ($parent !== null) {
                $chosen[$parent['id']] = self::detail($parent)." ({$suffix})";
            }
        }
        foreach (array_slice($chosen, 0, self::LIMIT, true) as $id => $detail) {
            $c->report->add(new Finding(self::NAME, FindingCode::OwnerSample, 'form_submissions', $id, $detail));
        }
    }

    /**
     * @return list<array{id: int, legacy: int, type: string, status: string}> induk hasil migrasi, urut legacy_id
     */
    private static function parents(): array
    {
        $rows = DB::table('form_submissions as s')->leftJoin('schemes as sc', 'sc.id', '=', 's.scheme_id')
            ->leftJoin('submission_types as t', 't.id', '=', 'sc.submission_type_id')
            ->whereNotNull('s.legacy_id')->whereNull('s.parent_submission_id')->orderBy('s.legacy_id')
            ->get(['s.id', 's.legacy_id', 's.status', 't.name as type']);
        $parents = [];
        foreach ($rows as $raw) {
            $row = LegacyRow::of('form_submissions', $raw);
            $parents[] = ['id' => $row->id(), 'legacy' => $row->int('legacy_id'), 'type' => $row->nullableString('type') ?? 'tanpa jenis', 'status' => $row->string('status')];
        }

        return $parents;
    }

    /**
     * @param  list<array{id: int, legacy: int, type: string, status: string}>  $parents
     * @return list<array{id: int, legacy: int, type: string, status: string}> legacy_id terkecil per pasangan, urut jenis lalu status
     */
    private static function pairs(array $parents): array
    {
        $pairs = [];
        foreach ($parents as $parent) {
            $pairs["{$parent['type']}\0{$parent['status']}"] ??= $parent;
        }
        ksort($pairs, SORT_STRING);

        return array_values($pairs);
    }

    /**
     * @param  list<array{id: int, legacy: int, type: string, status: string}>  $parents
     * @param  array<int, true>  $ids
     * @param  array<int, string>  $chosen
     * @return array{id: int, legacy: int, type: string, status: string}|null
     */
    private static function firstUnchosen(array $parents, array $ids, array $chosen): ?array
    {
        foreach ($parents as $parent) {
            if (isset($ids[$parent['id']]) && !isset($chosen[$parent['id']])) {
                return $parent;
            }
        }

        return null;
    }

    /**
     * @return array<string, array<int, true>> akhiran detail => id induk yang memenuhinya
     */
    private static function extras(): array
    {
        $monevTwo = DB::table('form_submissions as c')->join('form_phase_details as d', 'd.id', '=', 'c.form_phase_detail_id')
            ->where('d.deadline_cycle', 2)->whereNotNull('c.parent_submission_id')->select('c.parent_submission_id as id');

        return [
            'punya luaran' => self::ids(DB::table('research_outputs')->select('form_submission_id as id')),
            'punya laporan Monev II' => self::ids($monevTwo),
            'punya catatan revisi' => self::ids(DB::table('review_summaries')->select('form_submission_id as id')),
        ];
    }

    /**
     * @return array<int, true>
     */
    private static function ids(Builder $query): array
    {
        $ids = [];
        foreach ($query->distinct()->get() as $raw) {
            $ids[LegacyRow::of('form_submissions', $raw)->int('id')] = true;
        }

        return $ids;
    }

    /**
     * @param  array{id: int, legacy: int, type: string, status: string}  $parent
     */
    private static function detail(array $parent): string
    {
        return "jenis {$parent['type']}, {$parent['status']}, v1 #{$parent['legacy']}";
    }
}
