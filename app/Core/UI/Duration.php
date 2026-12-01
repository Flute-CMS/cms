<?php

declare(strict_types = 1);

namespace Flute\Core\UI;

use Carbon\CarbonInterval;

/** Seconds as interface text and as the value of `<x-duration-field>`. Zero seconds means "forever". */
final class Duration
{
    public const FOREVER = 'forever';

    public const UNITS = [
        'minutes' => 60,
        'hours' => 3600,
        'days' => 86400,
        'weeks' => 604800,
        'months' => 2592000,
    ];

    private const YEAR = 31536000;

    private const AVERAGE_MONTH = 2629743;

    private const MAX_AMOUNT = 100000;

    /**
     * Seconds from a submitted `<x-duration-field name>`: the script fills `name`, without it the
     * browser sends `name_amount` + `name_unit`. 0 = forever, null = nothing usable was sent.
     *
     * @param array<array-key, mixed> $input
     */
    public static function fromInput(array $input, string $name): ?int
    {
        $unit = is_string($input[$name . '_unit'] ?? null) ? $input[$name . '_unit'] : '';
        $seconds = $input[$name] ?? null;

        if (is_string($seconds) && ctype_digit($seconds) || is_int($seconds) && $seconds >= 0) {
            $seconds = min((int) $seconds, self::MAX_AMOUNT * self::UNITS['months']);

            return $seconds > 0 || $unit === self::FOREVER ? $seconds : null;
        }

        if ($unit === self::FOREVER) {
            return 0;
        }

        $amount = $input[$name . '_amount'] ?? null;
        $amount = is_string($amount) && ctype_digit($amount) || is_int($amount) ? (int) $amount : 0;

        if (!isset(self::UNITS[$unit]) || $amount < 1 || $amount > self::MAX_AMOUNT) {
            return null;
        }

        return $amount * self::UNITS[$unit];
    }

    /**
     * The largest unit that divides the value evenly; a remainder is rounded up in the smallest unit.
     *
     * @param array<string, int> $units
     * @return array{0: int, 1: string}
     */
    public static function split(int $seconds, array $units = self::UNITS): array
    {
        if ($seconds <= 0) {
            return [0, self::FOREVER];
        }

        arsort($units);

        foreach ($units as $unit => $size) {
            if (( $seconds % $size ) === 0) {
                return [intdiv($seconds, $size), $unit];
            }
        }

        $unit = (string) array_key_last($units);

        return [(int) ceil($seconds / $units[$unit]), $unit];
    }

    /** "7 days", "2 weeks", "Forever" — in the current locale. */
    public static function label(int $seconds): string
    {
        if ($seconds <= 0) {
            return __('def.duration.forever');
        }

        // A limit of whole years reads as years, not as "521 weeks 3 days".
        if (( $seconds % self::YEAR ) === 0) {
            return CarbonInterval::years(intdiv($seconds, self::YEAR))->forHumans();
        }

        // Terms typed on 1.x sites as average months (30.44 days) read as months, not as "43830 minutes".
        if (( $seconds % self::AVERAGE_MONTH ) === 0) {
            return CarbonInterval::months(intdiv($seconds, self::AVERAGE_MONTH))->forHumans();
        }

        [$amount, $unit] = self::split($seconds);

        $interval = match ($unit) {
            'minutes' => CarbonInterval::minutes($amount),
            'hours' => CarbonInterval::hours($amount),
            'days' => CarbonInterval::days($amount),
            'weeks' => CarbonInterval::weeks($amount),
            default => CarbonInterval::months($amount),
        };

        // 45 days as typed, not "6 weeks 3 days": split() only leaves days when weeks do not divide.
        return $unit === 'days' ? $interval->forHumans(['skip' => ['week']]) : $interval->forHumans();
    }

    /** The two leading parts of what is left: "2 d 4 h", "3 h 20 min", "5 min"; never under a minute. */
    public static function short(int $seconds): string
    {
        $minutes = max(1, intdiv($seconds, 60));
        $parts = [
            'd' => intdiv($minutes, 1440),
            'h' => intdiv($minutes % 1440, 60),
            'min' => $minutes % 60,
        ];
        $text = [];
        $taken = 0;

        foreach ($parts as $unit => $count) {
            if ($taken === 0 && $count === 0) {
                continue;
            }

            if ($taken++ === 2) {
                break;
            }

            if ($count > 0) {
                $text[] = __('def.duration.short.' . $unit, ['count' => $count]);
            }
        }

        return implode(' ', $text);
    }
}
