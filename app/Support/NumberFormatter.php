<?php

namespace App\Support;

class NumberFormatter
{
    /**
     * Format quantity for display using Indonesian separators.
     *
     * Examples:
     * 1000.000 => 1.000
     * 2.500    => 2,5
     * 0.125    => 0,125
     * 0.000    => 0
     */
    public static function quantity(int|float|string|null $value): string
    {
        $formatted = number_format(
            (float) ($value ?? 0),
            3,
            ',',
            '.'
        );

        return rtrim(rtrim($formatted, '0'), ',');
    }

    /**
     * Format quantity for numeric input.
     *
     * Examples:
     * 1000.000 => 1000
     * 2.500    => 2.5
     * 0.125    => 0.125
     * 0.000    => 0
     */
    public static function quantityInput(int|float|string|null $value): string
    {
        $formatted = number_format(
            (float) ($value ?? 0),
            3,
            '.',
            ''
        );

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
