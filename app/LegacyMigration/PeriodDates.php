<?php

namespace App\LegacyMigration;

use App\Enums\DeadlineType;
use App\LegacyMigration\Exceptions\InvalidRule;
use App\LegacyMigration\Periods\PeriodDateOrder;
use Carbon\CarbonImmutable;

/**
 * Tanggal evaluasi, revisi, luaran, dan monev periode v1 yang masih aktif, boleh diisi pemilik di
 * database/legacy/period_dates.php sebagai jam dinding Makassar ('YYYY-MM-DD HH:MM'), zona yang sama dengan LegacyRow.
 * Batas Pengiriman tidak ada di sini: v1 sudah menyimpannya (close_time). BR-FE-25: jenis tenggat tetap.
 */
final readonly class PeriodDates
{
    private const SINGLE = ['evaluation' => DeadlineType::Evaluation, 'revision' => DeadlineType::Revision, 'output' => DeadlineType::Output];

    private const CYCLE = ['submit' => DeadlineType::Submit, 'evaluation' => DeadlineType::Evaluation];

    /**
     * @param  array<int, array<string, CarbonImmutable|null>>  $periods  id periode => kunci rata ('evaluation', 'monev.1.submit') => tanggal
     */
    private function __construct(private array $periods) {}

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw InvalidRule::file('berkas tanggal periode tidak ditemukan');
        }

        return self::build(new RuleValue(require $path));
    }

    /**
     * @param  array<int, array<string, string|null|array<int, array<string, string|null>>>>  $entries  id periode v1 => entri
     */
    public static function of(array $entries): self
    {
        return self::build(new RuleValue($entries));
    }

    /**
     * Pemilik mengisi setidaknya satu tanggal periode ini. Tanpa itu kalendernya diturunkan dari v1 (keputusan
     * pemilik P9); entri yang terisi sebagian tetap berhenti di missing() karena maksud pemiliknya belum lengkap.
     */
    public function provided(int $periodId): bool
    {
        return array_filter($this->periods[$periodId] ?? [], static fn (?CarbonImmutable $at): bool => $at !== null) !== [];
    }

    /**
     * @return list<string> kunci yang belum diisi, seluruh kunci bila periode tidak tercatat
     */
    public function missing(int $periodId, int $cycles): array
    {
        $filled = $this->periods[$periodId] ?? [];

        return array_values(array_filter(
            self::keys($cycles),
            static fn (string $key): bool => ($filled[$key] ?? null) === null,
        ));
    }

    /**
     * Dipanggil hanya bila missing() kosong.
     *
     * @return list<array{type: DeadlineType, cycle: ?int, at: CarbonImmutable}>
     */
    public function dates(int $periodId, int $cycles): array
    {
        $filled = $this->periods[$periodId] ?? [];

        $out = [];
        foreach (self::SINGLE as $key => $type) {
            $at = $filled[$key] ?? throw InvalidRule::at('submission_periods', $periodId, $key, 'belum diisi');
            $out[] = ['type' => $type, 'cycle' => null, 'at' => $at];
        }
        for ($cycle = 1; $cycle <= $cycles; $cycle++) {
            foreach (self::CYCLE as $field => $type) {
                $key = "monev.{$cycle}.{$field}";
                $at = $filled[$key] ?? throw InvalidRule::at('submission_periods', $periodId, $key, 'belum diisi');
                $out[] = ['type' => $type, 'cycle' => $cycle, 'at' => $at];
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private static function keys(int $cycles): array
    {
        if ($cycles < 0 || $cycles > DeadlineType::MAX_CYCLE) {
            throw InvalidRule::file('jumlah siklus monev harus 0..'.DeadlineType::MAX_CYCLE);
        }

        $keys = array_keys(self::SINGLE);
        for ($cycle = 1; $cycle <= $cycles; $cycle++) {
            foreach (array_keys(self::CYCLE) as $field) {
                $keys[] = "monev.{$cycle}.{$field}";
            }
        }

        return $keys;
    }

    private static function build(RuleValue $file): self
    {
        $entries = $file->entries() ?? throw InvalidRule::file('tanggal periode harus mengembalikan array');

        $periods = [];
        foreach ($entries as $id => $entry) {
            if (!is_int($id)) {
                throw InvalidRule::file('kunci tanggal periode harus id periode v1 (bilangan bulat)');
            }
            $periods[$id] = self::period($id, $entry);
            PeriodDateOrder::inFile($id, $periods[$id]);
        }

        return new self($periods);
    }

    /**
     * @return array<string, CarbonImmutable|null>
     */
    private static function period(int $id, RuleValue $entry): array
    {
        $fields = $entry->entries() ?? throw InvalidRule::at('submission_periods', $id, '*', 'entri harus array');

        $flat = [];
        foreach ($fields as $key => $value) {
            if ($key === 'monev') {
                $flat += self::monev($id, $value);

                continue;
            }
            if (!isset(self::SINGLE[$key])) {
                throw InvalidRule::at('submission_periods', $id, (string) $key, 'kunci tidak dikenal');
            }
            $flat[$key] = self::instant($id, $key, $value);
        }

        return $flat;
    }

    /**
     * @return array<string, CarbonImmutable|null>
     */
    private static function monev(int $id, RuleValue $cycles): array
    {
        $entries = $cycles->entries() ?? throw InvalidRule::at('submission_periods', $id, 'monev', 'harus array siklus');

        $flat = [];
        foreach ($entries as $cycle => $entry) {
            $flat += self::cycle($id, $cycle, $entry);
        }

        return $flat;
    }

    /**
     * @return array<string, CarbonImmutable|null>
     */
    private static function cycle(int $id, int|string $cycle, RuleValue $entry): array
    {
        $label = "monev.{$cycle}";
        if (!is_int($cycle) || $cycle < 1 || $cycle > DeadlineType::MAX_CYCLE) {
            throw InvalidRule::at('submission_periods', $id, $label, 'siklus harus 1..'.DeadlineType::MAX_CYCLE);
        }
        $fields = $entry->entries() ?? throw InvalidRule::at('submission_periods', $id, $label, 'entri harus array');

        $flat = [];
        foreach ($fields as $field => $value) {
            if (!isset(self::CYCLE[$field])) {
                throw InvalidRule::at('submission_periods', $id, "{$label}.{$field}", 'kunci tidak dikenal');
            }
            $flat["{$label}.{$field}"] = self::instant($id, "{$label}.{$field}", $value);
        }

        return $flat;
    }

    private static function instant(int $id, int|string $key, RuleValue $value): ?CarbonImmutable
    {
        if ($value->isNull()) {
            return null;
        }

        $text = $value->string() ?? '';
        // Pola ketat dulu: createFromFormat melempar pada teks yang tidak cocok.
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $text) !== 1 || !CarbonImmutable::canBeCreatedFromFormat($text, 'Y-m-d H:i')) {
            throw InvalidRule::at('submission_periods', $id, (string) $key, 'harus "YYYY-MM-DD HH:MM"');
        }
        $at = CarbonImmutable::parse($text, LegacyRow::LOCAL_ZONE);
        // Round trip menolak tanggal yang digulung ('2026-02-31').
        if ($at->format('Y-m-d H:i') !== $text) {
            throw InvalidRule::at('submission_periods', $id, (string) $key, 'harus "YYYY-MM-DD HH:MM"');
        }

        return $at;
    }
}
