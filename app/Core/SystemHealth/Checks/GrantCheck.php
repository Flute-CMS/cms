<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;
use Flute\Core\Update\Package\IonCubePaths;

final class GrantCheck implements HealthProbe
{
    public function __construct(
        private readonly PlatformInstallationStore $installation,
    ) {
    }

    public function key(): string
    {
        return 'ioncube.grant';
    }

    public function check(): HealthResult
    {
        $token = $this->installation->installationToken();
        if ($token === null || IonCubePaths::encodedDirectories(path('app/Modules')) === []) {
            return HealthResult::ok('', ['reason' => 'idle']);
        }

        $status = InstallationGrantCache::status(storage_path(InstallationGrantCache::DIRECTORY), $token, time());
        if ($status === null) {
            return HealthResult::fail('no licence grant in the cache', [
                'reason' => 'missing',
                'command' => CronBeatCheck::crontab(),
            ]);
        }

        $details = ['age' => $status['age'], 'remaining' => $status['remaining']];

        return $status['urgent']
            ? HealthResult::fail(
                "licence grant expires in {$status['remaining']} h",
                $details
                + [
                    'reason' => 'expiring',
                    'command' => CronBeatCheck::crontab(),
                ],
            )
            : HealthResult::ok('', $details + ['reason' => 'fresh']);
    }
}
