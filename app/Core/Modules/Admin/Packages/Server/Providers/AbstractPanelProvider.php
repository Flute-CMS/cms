<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Providers;

use Flute\Admin\Packages\Server\Contracts\PanelProvider;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Defaults for PanelProvider implementations: multi-server, no live metrics or status; providers override what differs.
 */
abstract class AbstractPanelProvider implements PanelProvider
{
    public function isSingleServer(): bool
    {
        return false;
    }

    public function providesMetrics(): bool
    {
        return false;
    }

    public function consoleTransport(): string
    {
        return PanelProvider::CONSOLE_NONE;
    }

    public function consoleLog(PanelConnection $connection, string $identifier): string
    {
        return '';
    }

    public function liveStatus(PanelConnection $connection, string $identifier): ?array
    {
        return null;
    }
}
