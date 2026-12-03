<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Services;

/**
 * Legacy: nothing renders the Platform dashboard any more; only the period guard remains.
 */
class DashboardService
{
    public const PAYMENT_PERIODS = [
        '7d' => 7,
        '30d' => 30,
        '90d' => 90,
        '180d' => 180,
        '365d' => 365,
        'all' => null,
    ];

    /** Kept so 1.x modules boot: their dashboard tabs have no place since the admin home moved to HomeProviderRegistry. */
    public function addTab(mixed ...$args): void
    {
    }

    protected function normalizeDashboardPeriod(mixed $period, string $fallback): string
    {
        if (!is_scalar($period)) {
            return $fallback;
        }

        $period = trim((string) $period);

        return array_key_exists($period, self::PAYMENT_PERIODS) ? $period : $fallback;
    }
}
