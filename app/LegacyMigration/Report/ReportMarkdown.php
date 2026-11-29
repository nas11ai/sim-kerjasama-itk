<?php

namespace App\LegacyMigration\Report;

/** Potongan markdown laporan migrasi: bagian berjudul dan tabel. */
final class ReportMarkdown
{
    /**
     * @param  list<string>  $body
     * @return list<string> kosong bila $body kosong, supaya bagian tanpa isi tidak ditulis
     */
    public static function section(string $heading, array $body): array
    {
        return $body === [] ? [] : ["## {$heading}", '', ...$body, ''];
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|int>>  $rows
     * @return list<string>
     */
    public static function tableSection(string $heading, array $columns, array $rows): array
    {
        return $rows === [] ? [] : self::section($heading, self::table($columns, $rows));
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|int>>  $rows
     * @return list<string> kepala tabel selalu ditulis, juga tanpa baris
     */
    public static function table(array $columns, array $rows): array
    {
        return [
            self::row($columns),
            self::row(array_fill(0, count($columns), '---')),
            ...array_map(self::row(...), $rows),
        ];
    }

    /**
     * @param  list<string|int>  $cells
     */
    private static function row(array $cells): string
    {
        return '| '.implode(' | ', array_map(self::escape(...), $cells)).' |';
    }

    /**
     * Sel tabel dan isi butir: pipa dan backtick diberi garis miring, baris baru jadi spasi.
     */
    public static function escape(string|int $text): string
    {
        return str_replace(['|', '`', "\r\n", "\n", "\r"], ['\\|', '\\`', ' ', ' ', ' '], (string) $text);
    }
}
