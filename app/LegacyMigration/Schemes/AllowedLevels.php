<?php

namespace App\LegacyMigration\Schemes;

use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use Illuminate\Support\Facades\DB;

/**
 * TKT yang diizinkan per skema (Keputusan builder 7): rentang v1 "4-6" menjadi level 4, 5, 6;
 * "-" berarti tidak ada. Bentuk lain dilaporkan dan tidak menghasilkan level.
 */
final class AllowedLevels
{
    private const JOIN = 'scheme_level_of_technology_readinesses';

    private const LEVELS = 'level_of_technology_readinesses';

    private const TRL = 'technology_readiness_levels';

    public function __construct(private readonly string $step) {}

    public function migrate(MigrationContext $context): void
    {
        $trlIds = $this->trlIds();
        $ranges = $this->readRanges($context);
        $sourceRows = [];
        $written = 0;

        foreach ($context->source->table(self::JOIN)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of(self::JOIN, $raw);
            $sourceRows[] = $original;
            if (RuleSkip::applies($context, $this->step, $original)) {
                continue;
            }

            $row = $context->rules->apply($original);
            $schemeId = $context->ids->find('schemes', $row->int('scheme_id'), 'schemes');
            $levels = $ranges[$row->int('level_of_technology_readiness_id')] ?? null;
            if ($schemeId === null || $levels === null) {
                $context->report->add(new Finding($this->step, FindingCode::OrphanReference, self::JOIN, $row->id(), 'skema atau tingkat TKT tidak terpetakan'));

                continue;
            }

            // Rentang yang tumpang tindih menghasilkan pasangan ganda; insertOrIgnore membuangnya (primary key).
            foreach ($levels as $level) {
                $written += DB::table('scheme_allowed_trls')->insertOrIgnore(['scheme_id' => $schemeId, 'trl_id' => $trlIds[$level]]);
            }
        }

        $context->archive->archive(self::JOIN, $sourceRows);
        $context->report->count(new RowCount($this->step, self::JOIN, count($sourceRows), 'scheme_allowed_trls', $written));
    }

    /**
     * @return array<int, list<int>> id baris TKT v1 => level
     */
    private function readRanges(MigrationContext $context): array
    {
        $sourceRows = [];
        $ranges = [];

        foreach ($context->source->table(self::LEVELS)->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of(self::LEVELS, $raw);
            $sourceRows[] = $original;
            if (RuleSkip::applies($context, $this->step, $original)) {
                continue;
            }

            $row = $context->rules->apply($original);
            $levels = self::parse(trim($row->string('tingkat')));
            if ($levels === null) {
                $context->report->add(new Finding($this->step, FindingCode::InvalidValue, self::LEVELS, $row->id(), 'tingkat bukan rentang TKT'));

                continue;
            }
            $ranges[$row->id()] = $levels;
        }

        $context->archive->archive(self::LEVELS, $sourceRows);
        $context->report->count(new RowCount($this->step, self::LEVELS, count($sourceRows), self::TRL, count($ranges)));

        return $ranges;
    }

    /**
     * @return list<int>|null null bila bukan rentang TKT
     */
    private static function parse(string $text): ?array
    {
        if ($text === '-') {
            return [];
        }
        if (preg_match('/\A(\d)-(\d)\z/', $text, $match) !== 1) {
            return null;
        }
        $from = (int) $match[1];
        $to = (int) $match[2];

        return $from >= 1 && $from <= $to ? range($from, $to) : null;
    }

    /**
     * @return array<int, int> level 1..9 => id technology_readiness_levels
     */
    private function trlIds(): array
    {
        $ids = [];
        foreach (DB::table(self::TRL)->get(['id', 'level']) as $raw) {
            $row = LegacyRow::of(self::TRL, $raw);
            $ids[$row->int('level')] = $row->id();
        }

        foreach (range(1, 9) as $level) {
            if (!array_key_exists($level, $ids)) {
                throw MissingReferenceData::for(self::TRL, 'TKT 1-9');
            }
        }

        return $ids;
    }
}
