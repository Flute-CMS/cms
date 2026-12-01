<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Platform\Update\PackageTarget;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;
use Flute\Core\Update\Package\PackageRuntime;

/** Encoded packages built for another installation, PHP minor, thread safety or domain. */
final class PackageTargetCheck implements HealthProbe
{
    public function __construct(
        private readonly DomainCheck $domain,
    ) {
    }

    public function key(): string
    {
        return 'ioncube.target';
    }

    public function check(): HealthResult
    {
        $packages = PackageTarget::scan(PackageRuntime::current());
        if ($packages === []) {
            return HealthResult::ok('', ['reason' => 'idle']);
        }

        $modules = static fn(PackageTarget $state): string => implode(', ', array_map(
            basename(...),
            array_keys(array_filter($packages, static fn(array $package): bool => $package['state'] === $state)),
        ));

        $stale = $modules(PackageTarget::Stale);
        if ($stale !== '') {
            return HealthResult::fail('packages built for another target', [
                'reason' => 'stale',
                'modules' => $stale,
                'action' => 'refreshPackages',
            ]);
        }

        $waiting = $modules(PackageTarget::Waiting);
        if ($waiting !== '') {
            $move = $this->domain->check()->details;

            return HealthResult::warn('packages wait for app.url to follow the new domain', [
                'reason' => isset($move['date']) ? 'waiting' : 'waiting_undated',
                'modules' => $waiting,
                'domain' => (string) ( $move['domain'] ?? '' ),
                'date' => (string) ( $move['date'] ?? '' ),
            ]);
        }

        return HealthResult::ok('', ['reason' => 'ok']);
    }
}
