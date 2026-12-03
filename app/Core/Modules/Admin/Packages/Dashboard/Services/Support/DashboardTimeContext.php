<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Services\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Application and DB timezones plus the current moment, shared by the analytics calculators.
 */
class DashboardTimeContext
{
    public readonly DateTimeZone $appTz;

    public readonly DateTimeZone $dbTz;

    public readonly DateTimeImmutable $now;

    public function __construct()
    {
        $this->appTz = new DateTimeZone(config('app.timezone', 'UTC'));
        $this->dbTz = new DateTimeZone('UTC');
        $this->now = new DateTimeImmutable('now', $this->appTz);
    }
}
