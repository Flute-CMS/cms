<?php

declare(strict_types = 1);

namespace Flute\Core\UI;

use Carbon\CarbonInterface;
use Carbon\CarbonInterval;

/**
 * "3 hours ago" by the rule the kit script uses when it refreshes `<x-relative-time>`: the unit by distance, the count
 * rounded, days counted in calendar midnights up to a month. Text printed only on the server (an admin list) then
 * reads the same as the page next to it.
 */
final class RelativeTime
{
    private const STEPS = [
        [3600,        'minutes', 60],
        [86400,       'hours',   3600],
        [2592000,     'days',    86400],
        [31536000,    'months',  2592000],
        [PHP_INT_MAX, 'years',   31536000],
    ];

    public static function text(CarbonInterface $moment, CarbonInterface $now): string
    {
        $left = $moment->getTimestamp() - $now->getTimestamp();
        if (abs($left) < 45) {
            return $moment->translate('diff_now');
        }
        foreach (self::STEPS as [$limit, $unit, $size]) {
            if (abs($left) >= $limit) {
                continue;
            }
            $count = $unit === 'days'
                ? (int) round($now->copy()->startOfDay()->diffInDays($moment->copy()->startOfDay()))
                : (int) round($left / $size);
            if ($unit === 'days' && abs($count) === 1) {
                return $moment->translate($count < 0 ? 'diff_yesterday' : 'diff_tomorrow');
            }
            $interval = CarbonInterval::make(abs($count) . ' ' . $unit) ?? CarbonInterval::seconds(abs($left));
            // A positive interval reads as the past ("ago"), an inverted one as the future.
            $interval->invert = $count > 0 ? 1 : 0;

            return $interval
                ->locale($moment->locale())
                ->forHumans([
                    'syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW,
                    'skip' => 'week',
                ]);
        }

        return '';
    }
}
