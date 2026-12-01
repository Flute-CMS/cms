<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

/**
 * A posted number as the money columns hold it. Null means «not a number, or outside
 * the column» — the form reports it as a field error; nothing is ever clamped.
 */
final class MoneyInput
{
    /** `decimal(10,2)`: 0 … 99 999 999.99. */
    public static function amount(mixed $value): ?float
    {
        return self::within($value, 0.0, 99_999_999.99, 2);
    }

    /** `decimal(5,2)`: 0 … 999.99. */
    public static function percent(mixed $value): ?float
    {
        return self::within($value, 0.0, 999.99, 2);
    }

    /** `decimal(18,8)`, positive: 0.00000001 … 9 999 999 999. */
    public static function rate(mixed $value): ?float
    {
        return self::within($value, 0.00000001, 9_999_999_999.0, 8);
    }

    public static function blank(mixed $value): bool
    {
        return $value === null || is_string($value) && trim($value) === '';
    }

    private static function within(mixed $value, float $min, float $max, int $places): ?float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if (!is_int($value) && !is_float($value) && !( is_string($value) && is_numeric($value) )) {
            return null;
        }

        // Rounded as the column will round it, so 999.995 is refused like 1000.
        $number = round((float) $value, $places);

        return is_finite($number) && $number >= $min && $number <= $max ? $number : null;
    }
}
