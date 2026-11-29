<?php

namespace App\LegacyMigration\Outputs;

use App\LegacyMigration\LegacyRow;
use Database\Seeders\OutputTypeDefinitionSeeder;

/**
 * Membaca kolom satu baris v1 dan mencatat kolom yang terisi tetapi tidak sah (dikosongkan) atau diturunkan.
 */
final class OutputReader
{
    private const INVALID = 'dikosongkan';

    private const BLANK = 'kosong di v1';

    /** @var array<string, string> kolom v1 => sebab dikosongkan */
    private array $invalid = [];

    /** @var list<string> */
    private array $derived = [];

    public function __construct(private readonly LegacyRow $row) {}

    public function text(string $column): ?string
    {
        return OutputValues::text($this->row->nullableString($column));
    }

    public function year(string $column): ?int
    {
        [$year, $derived] = OutputValues::year($this->row->nullableString($column));
        if ($derived) {
            $this->derived[] = $column;
        }

        return $this->checked($column, $year);
    }

    public function yearOfDate(string $column): ?int
    {
        return $this->checked($column, OutputValues::yearOfDate($this->row->nullableString($column)));
    }

    public function url(string $column): ?string
    {
        return $this->checked($column, OutputValues::url($this->row->nullableString($column)));
    }

    public function date(string $column): ?string
    {
        return $this->checked($column, OutputValues::date($this->row->nullableString($column)));
    }

    /**
     * Kolom rujukan atau pilihan: terisi di v1 tetapi tidak berpadanan di v2 = dikosongkan.
     */
    public function choice(string $column, ?string $mapped): ?string
    {
        return $this->checked($column, $mapped, $this->row->nullableString($column));
    }

    /**
     * @param  array<string, string|int|null>  $values  hanya kunci yang bersumber; sisanya null
     * @param  array<string, string>  $sources  kunci => kolom v1 (OutputMapper::sourceColumns)
     */
    public function output(string $type, array $values, array $sources): MappedOutput
    {
        $metadata = [];
        foreach (OutputTypeDefinitionSeeder::definitions()[$type]['fields'] as $field) {
            $key = $field['key'];
            if (!is_string($key)) {
                continue;
            }
            $metadata[$key] = $values[$key] ?? null;
            if (($field['required'] ?? false) === true) {
                $this->blankRequired($metadata[$key], $sources[$key] ?? null);
            }
        }

        return new MappedOutput($type, $metadata, $this->invalid, $this->derived);
    }

    /**
     * @template T of string|int
     *
     * @param  T|null  $value
     * @return T|null
     */
    private function checked(string $column, string|int|null $value, ?string $source = null): string|int|null
    {
        $source ??= $this->row->nullableString($column);
        if ($value === null && OutputValues::text($source) !== null) {
            $this->invalid[$column] = self::INVALID;
        }

        return $value;
    }

    /**
     * BR-RO-09 — isian wajib yang kolom sumbernya kosong di v1 tetap kosong (keputusan builder 4) dan dilaporkan.
     */
    private function blankRequired(string|int|null $value, ?string $column): void
    {
        if ($value !== null || $column === null || OutputValues::text($this->row->nullableString($column)) !== null) {
            return;
        }
        $this->invalid[$column] = self::BLANK;
    }
}
