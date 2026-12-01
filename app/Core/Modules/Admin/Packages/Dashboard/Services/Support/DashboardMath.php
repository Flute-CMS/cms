<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Services\Support;

/**
 * Small math helpers shared by the dashboard analytics collaborators.
 */
class DashboardMath
{
    /**
     * Signed % change. A zero previous value gives +100% when $zeroPrevPositive, else 0.
     */
    public static function percentDiff(float $current, float $previous, bool $zeroPrevPositive = true): float
    {
        if ($previous > 0) {
            return ( ( $current - $previous ) / $previous ) * 100;
        }

        if ($zeroPrevPositive) {
            return $current > 0 ? 100 : 0;
        }

        return 0;
    }
}
