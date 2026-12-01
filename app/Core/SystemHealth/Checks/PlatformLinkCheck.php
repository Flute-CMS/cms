<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;

final class PlatformLinkCheck implements HealthProbe
{
    public function __construct(
        private readonly PlatformInstallationStore $installation,
    ) {
    }

    public function key(): string
    {
        return 'platform.link';
    }

    public function check(): HealthResult
    {
        if ($this->installation->status() !== 'active') {
            return HealthResult::ok('not connected', ['reason' => 'idle']);
        }

        // The token is stored encrypted with app.key: a new key (fresh install, lost config) cannot read it back.
        if ($this->installation->installationToken() === null) {
            return HealthResult::fail('the installation token does not decrypt with the current app.key', [
                'reason' => 'key_changed',
                'url' => '/admin/platform/connect',
            ]);
        }

        return HealthResult::ok('', [
            'reason' => 'ok',
            'installation' => (string) $this->installation->installationId(),
        ]);
    }
}
