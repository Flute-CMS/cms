<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use InvalidArgumentException;

/**
 * Money as integers: a float never takes part in money arithmetic; rounding is half away from zero.
 */
final class Minor
{
    public const PLACES = 2;

    private const RATE_PLACES = 8;

    private const PERCENT_PLACES = 4;

    /**
     * @param int $places decimals of the unit: 2 for the balance, the currency's own for a gateway amount
     *
     * @throws InvalidArgumentException not a plain decimal number
     */
    public static function of(int|float|string $amount, int $places = self::PLACES): int
    {
        return self::scaled($amount, $places, 15);
    }

    public static function decimal(int $minor, int $places = self::PLACES): string
    {
        $sign = $minor < 0 ? '-' : '';
        if ($places === 0) {
            return $sign . abs($minor);
        }

        $digits = str_pad((string) abs($minor), $places + 1, '0', STR_PAD_LEFT);

        return $sign . substr($digits, 0, -$places) . '.' . substr($digits, -$places);
    }

    /** For the contracts that still speak float (wallet API, events, entity properties). */
    public static function major(int $minor): float
    {
        return (float) self::decimal($minor);
    }

    public static function percent(int $minor, int|float|string $percent): int
    {
        return self::times($minor, self::scaled($percent, self::PERCENT_PLACES, 6), 10 ** ( self::PERCENT_PLACES + 2 ));
    }

    /** $minor multiplied by an exchange rate; the one place a converted amount is rounded. */
    public static function convert(int $minor, int|float|string $rate): int
    {
        return self::times($minor, self::scaled($rate, self::RATE_PLACES, 10), 10 ** self::RATE_PLACES);
    }

    public static function share(int $total, int $part, int $whole): int
    {
        if ($whole <= 0) {
            throw new InvalidArgumentException('A share needs a positive whole');
        }

        return self::times($total, $part, $whole);
    }

    private static function times(int $value, int $factor, int $divisor): int
    {
        if ($factor < 0) {
            throw new InvalidArgumentException('A rate, a percent or a share must not be negative');
        }

        $result = self::mulDiv(abs($value), $factor, $divisor);

        return $value < 0 ? -$result : $result;
    }

    /** Overflow-safe round(a * b / d): the product is never built as one int. */
    private static function mulDiv(int $a, int $b, int $d): int
    {
        if (( ( (float) $a * (float) $b ) / $d ) > 4.0e18) {
            throw new InvalidArgumentException('Amount is out of range');
        }

        $aq = intdiv($a, $d);
        $ar = $a % $d;
        $q = 0;
        $r = 0;

        for ($bit = ( PHP_INT_SIZE * 8 ) - 2; $bit >= 0; $bit--) {
            $q *= 2;
            $r *= 2;
            if ($r >= $d) {
                $q++;
                $r -= $d;
            }

            if (( ( $b >> $bit ) & 1 ) === 1) {
                $q += $aq;
                $r += $ar;
                if ($r >= $d) {
                    $q++;
                    $r -= $d;
                }
            }
        }

        return ( $r * 2 ) >= $d ? $q + 1 : $q;
    }

    private static function scaled(int|float|string $value, int $places, int $maxDigits): int
    {
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Amount must be a finite number');
            }
            // Four digits past the unit drop the binary tail (0.30000000000000004) and keep
            // what the number was written as (1.005, not 1.00499999999999989).
            $value = sprintf('%.' . ( $places + 4 ) . 'F', $value);
        }

        $value = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^([+-]?)(\d{1,' . $maxDigits . '})(?:\.(\d+))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException('Amount must be a decimal number');
        }

        $fraction = $m[3] ?? '';
        $scaled = (int) ( $m[2] . str_pad(substr($fraction, 0, $places), $places, '0') );
        if (( $fraction[$places] ?? '0' ) >= '5') {
            $scaled++;
        }

        return $m[1] === '-' ? -$scaled : $scaled;
    }
}
