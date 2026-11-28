<?php

namespace App\LegacyMigration;

use App\LegacyMigration\Exceptions\InvalidRule;

/**
 * Batas skema (dana, anggota, durasi) yang v1 tidak punya, diisi pemilik di
 * database/legacy/schemes.php. Entri yang salah satu nilainya null dianggap belum diisi.
 */
final readonly class SchemeLimits
{
    private const COLUMNS = ['max_budget', 'max_members', 'duration_months'];

    /**
     * @param  array<int, array{max_budget: int, max_members: int, duration_months: int}>  $limits
     */
    private function __construct(private array $limits) {}

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw InvalidRule::file('berkas batas skema tidak ditemukan');
        }

        return self::build((new RuleValue(require $path))->entries() ?? throw InvalidRule::file('batas skema harus mengembalikan array'));
    }

    /**
     * @param  array<int, array<string, int|string|float|null>>  $limits  id skema v1 => nilai per kolom
     */
    public static function of(array $limits): self
    {
        return self::build((new RuleValue($limits))->entries() ?? []);
    }

    /**
     * @return array{max_budget: int, max_members: int, duration_months: int}|null
     */
    public function for(int $v1SchemeId): ?array
    {
        return $this->limits[$v1SchemeId] ?? null;
    }

    /**
     * @param  array<array-key, RuleValue>  $entries
     */
    private static function build(array $entries): self
    {
        $filled = [];
        foreach ($entries as $id => $entry) {
            if (!is_int($id)) {
                throw InvalidRule::file('kunci batas skema harus id skema v1 (bilangan bulat)');
            }
            $values = self::values($id, $entry);
            if ($values !== null) {
                $filled[$id] = $values;
            }
        }

        return new self($filled);
    }

    /**
     * @return array{max_budget: int, max_members: int, duration_months: int}|null null bila ada nilai yang belum diisi
     */
    private static function values(int $id, RuleValue $entry): ?array
    {
        $fields = $entry->entries() ?? throw InvalidRule::at('schemes', $id, '*', 'entri harus array');
        foreach (array_keys($fields) as $column) {
            if (!in_array($column, self::COLUMNS, true)) {
                throw InvalidRule::at('schemes', $id, (string) $column, 'kolom tidak dikenal');
            }
        }

        $budget = self::field($id, $fields, 'max_budget', 1);
        // max_members 0 sah: tidak dibatasi (Scheme::memberLimit()).
        $members = self::field($id, $fields, 'max_members', 0);
        $duration = self::field($id, $fields, 'duration_months', 1);
        if ($budget === null || $members === null || $duration === null) {
            return null;
        }

        return ['max_budget' => $budget, 'max_members' => $members, 'duration_months' => $duration];
    }

    /**
     * @param  array<array-key, RuleValue>  $fields
     */
    private static function field(int $id, array $fields, string $column, int $minimum): ?int
    {
        $value = $fields[$column] ?? new RuleValue(null);
        if ($value->isNull()) {
            return null;
        }

        $int = $value->int();
        if ($int === null || $int < $minimum) {
            throw InvalidRule::at('schemes', $id, $column, "harus bilangan bulat >= {$minimum}");
        }

        return $int;
    }
}
