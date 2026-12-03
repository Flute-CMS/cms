<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Contracts;

use Flute\Core\SystemHealth\HealthResult;

/**
 * A module's answer to "does your part work right now", shown to operators at
 * `GET /health/deep`. One light read, no external call without a short timeout.
 */
interface HealthProbe
{
    /** Name in the report: `[a-z0-9_.]`. */
    public function key(): string;

    public function check(): HealthResult;
}
