<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;

final class PlatformSyncCheck implements HealthProbe
{
    private const STALE_HOURS = 24;

    public function __construct(
        private readonly PlatformInstallationStore $installation,
    ) {
    }

    public function key(): string
    {
        return 'platform.sync';
    }

    public function check(): HealthResult
    {
        if ($this->installation->status() !== 'active' || $this->installation->installationToken() === null) {
            return HealthResult::ok('not connected', ['reason' => 'idle']);
        }

        $error = $this->installation->lastError();
        if ($error !== null && $error !== '') {
            return HealthResult::warn('the last sync failed', ['reason' => 'error', 'error' => $error]);
        }

        $last = $this->installation->lastSyncAt();
        if ($last === null) {
            return HealthResult::warn('never synced', ['reason' => 'never']);
        }

        $hours = intdiv(max(0, time() - $last->getTimestamp()), 3600);

        return $hours >= self::STALE_HOURS ? HealthResult::warn("last sync {$hours} h ago", [
                'reason' => 'stale',
                'hours' => $hours,
            ]) : HealthResult::ok('', ['reason' => $hours === 0 ? 'recent' : 'ok', 'hours' => $hours]);
    }
}
