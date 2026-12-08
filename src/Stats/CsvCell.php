<?php

declare(strict_types=1);

namespace TDPQ\Stats;

/**
 * Makes a value safe to put in a CSV file that will be opened in a spreadsheet.
 *
 * Spreadsheets run a cell that starts with = + - or @ as a formula, and file names come from customers,
 * so such cells get a leading apostrophe, which spreadsheets show as plain text.
 * Numbers the plugin produced itself are left alone so they stay numbers.
 */
final class CsvCell
{
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    public static function escape(string|int|float $value): string|int|float
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }
        return in_array($value[0], self::FORMULA_STARTS, true) ? "'" . $value : $value;
    }

    /**
     * @param array<int, string|int|float> $cells
     * @return array<int, string|int|float>
     */
    public static function escapeRow(array $cells): array
    {
        return array_map([self::class, 'escape'], $cells);
    }
}
