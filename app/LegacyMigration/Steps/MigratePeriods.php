<?php

namespace App\LegacyMigration\Steps;

use App\Enums\DeadlineType;
use App\LegacyMigration\Exceptions\MissingPeriodDates;
use App\LegacyMigration\FormsV1\FormV1;
use App\LegacyMigration\FormsV1\FormV1Structure;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\PeriodDates;
use App\LegacyMigration\Periods\LinkedTypes;
use App\LegacyMigration\Periods\PeriodCalendar;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Periode v1 beserta tanggal dan tautan ke tahap Form v1 (desain §6.8, keputusan builder 6 dan 7).
 * Periode aktif memakai tanggal berkas pemilik; yang sudah berakhir ditutup di akhir periodenya (BR-FE-25).
 * Semua periode diperiksa dulu supaya pemilik mendapat daftar tanggal yang kurang sekali jalan.
 */
final class MigratePeriods implements Step
{
    public const NAME = 'periode';

    private const ARCHIVED = ['submission_categories', 'submission_category_statuses', 'scheme_submission_categories'];

    /** @var array<int, FormV1|null> */
    private array $forms = [];

    public function __construct(private readonly PeriodDates $dates) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $this->forms = [];
        $originals = [];
        $rows = [];
        foreach ($context->source->table('submission_periods')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('submission_periods', $raw);
            $originals[] = $original;
            if (!RuleSkip::applies($context, self::NAME, $original)) {
                $rows[] = $context->rules->apply($original);
            }
        }

        $plans = $this->plans($context, $rows);
        $names = array_count_values(array_map(static fn (LegacyRow $row): string => trim($row->string('period')), $rows));
        foreach ($plans as $plan) {
            $this->write($context, $plan, $names);
        }

        $context->archive->archive('submission_periods', $originals);
        foreach (self::ARCHIVED as $table) {
            $context->archive->archive($table, array_map(static fn (object $raw): LegacyRow => LegacyRow::of($table, $raw), $context->source->table($table)->orderBy('id')->get()->all()));
        }
        $context->report->count(new RowCount(self::NAME, 'submission_periods', count($originals), 'submission_periods', count($plans)));
    }

    /**
     * @param  list<LegacyRow>  $rows
     * @return list<array{row: LegacyRow, open: CarbonImmutable, close: CarbonImmutable, dates: list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>, forms: list<FormV1>, absent: list<string>}>
     */
    private function plans(MigrationContext $context, array $rows): array
    {
        $linked = LinkedTypes::read($context);
        $plans = [];
        $missing = [];
        foreach ($rows as $row) {
            $plan = $this->planOf($context, $row, $linked[$row->id()] ?? []);
            if ($plan === null) {
                continue;
            }
            if ($plan['absent'] !== []) {
                $missing[$row->id()] = $plan['absent'];
            }
            $plans[] = $plan;
        }
        // Daftar lengkap sebelum satu baris pun ditulis.
        if ($missing !== []) {
            throw MissingPeriodDates::for($missing);
        }

        return $plans;
    }

    /**
     * @param  list<int>  $types
     * @return array{row: LegacyRow, open: CarbonImmutable, close: CarbonImmutable, dates: list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>, forms: list<FormV1>, absent: list<string>}|null
     */
    private function planOf(MigrationContext $context, LegacyRow $row, array $types): ?array
    {
        $close = $row->localDateTime('close_time');
        if ($close === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submission_periods', $row->id(), 'close_time kosong, periode dilewati'));

            return null;
        }
        $forms = $this->formsOf($context, $row->id(), $types);
        $cycles = max([0, ...array_map(static fn (FormV1 $form): int => count($form->monev), $forms)]);
        $absent = $this->absentDates($row, $close, $cycles);
        $open = $row->localDateTime('open_time') ?? $row->utcDateTime('created_at') ?? $close;

        return ['row' => $row, 'open' => $open, 'close' => $close, 'forms' => $forms, 'absent' => $absent,
            'dates' => $absent === [] ? $this->datesOf($row, $close, $cycles) : []];
    }

    /**
     * Aktif = penutupan terakhir masih di depan; jam dinding Makassar dibandingkan sebagai instan, bukan sebagai tanggal.
     */
    private function isActive(LegacyRow $row, CarbonImmutable $close): bool
    {
        return ($row->localDateTime('last_progress_time') ?? $close)->isFuture();
    }

    /**
     * @return list<string> kunci berkas pemilik yang belum diisi; kosong untuk periode berakhir
     */
    private function absentDates(LegacyRow $row, CarbonImmutable $close, int $cycles): array
    {
        return $this->isActive($row, $close) ? $this->dates->missing($row->id(), $cycles) : [];
    }

    /**
     * @return list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>
     */
    private function datesOf(LegacyRow $row, CarbonImmutable $close, int $cycles): array
    {
        if (!$this->isActive($row, $close)) {
            return PeriodCalendar::closed($close, $row->localDateTime('last_progress_time') ?? $close, $cycles);
        }

        return [['type' => DeadlineType::Submit, 'cycle' => null, 'at' => $close], ...$this->dates->dates($row->id(), $cycles)];
    }

    /**
     * @param  list<int>  $types
     * @return list<FormV1>
     */
    private function formsOf(MigrationContext $context, int $periodId, array $types): array
    {
        $forms = [];
        foreach ($types as $type) {
            if (!array_key_exists($type, $this->forms)) {
                $this->forms[$type] = $context->ids->find('submission_types', $type, 'form_phases') === null ? null : FormV1Structure::forType($type);
            }
            $form = $this->forms[$type];
            if ($form === null) {
                $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submission_periods', $periodId, "jenis pengajuan #{$type} tidak dimigrasikan, tahapnya tidak ditautkan"));

                continue;
            }
            $forms[] = $form;
        }

        return $forms;
    }

    /**
     * @param  array{row: LegacyRow, open: CarbonImmutable, close: CarbonImmutable, dates: list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>, forms: list<FormV1>, absent: list<string>}  $plan
     * @param  array<string, int>  $names
     */
    private function write(MigrationContext $context, array $plan, array $names): void
    {
        $row = $plan['row'];
        $name = trim($row->string('period'));
        // Nama periode v2 unik: nama kembar diberi akhiran id v1.
        if ($names[$name] > 1) {
            $name .= " (v1 #{$row->id()})";
            $context->report->add(new Finding(self::NAME, FindingCode::DerivedValue, 'submission_periods', $row->id(), 'nama periode ganda diberi akhiran id v1'));
        }

        $periodId = DB::table('submission_periods')->insertGetId(['name' => $name, 'created_at' => $plan['open'], 'updated_at' => $row->utcDateTime('updated_at') ?? $plan['open']]);
        $context->ids->record('submission_periods', $row->id(), 'submission_periods', $periodId);

        foreach ($plan['dates'] as $date) {
            DB::table('submission_dates')->insert(['submission_period_id' => $periodId, 'type' => $date['type']->value, 'cycle' => $date['cycle'], 'datetime' => $date['at'], 'created_at' => $plan['open'], 'updated_at' => $plan['open']]);
        }
        foreach ($plan['forms'] as $form) {
            DB::table('submission_period_phases')->insert(['submission_period_id' => $periodId, 'form_phase_id' => $form->phaseId, 'created_at' => $plan['open'], 'updated_at' => $plan['open']]);
            DB::table('phase_version_pins')->insert(['submission_period_id' => $periodId, 'form_phase_id' => $form->phaseId, 'form_phase_version_id' => $form->versionId, 'pinned_at' => $plan['open'], 'created_at' => $plan['open'], 'updated_at' => $plan['open']]);
        }
    }
}
