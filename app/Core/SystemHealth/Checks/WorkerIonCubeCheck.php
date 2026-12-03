<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;
use Flute\Core\Update\Package\IonCubePaths;
use Flute\Core\Update\Package\PackageRuntime;

final class WorkerIonCubeCheck implements HealthProbe
{
    public function key(): string
    {
        return 'ioncube.worker';
    }

    public function check(): HealthResult
    {
        $modules = IonCubePaths::encodedDirectories(path('app/Modules'));
        if ($modules === [] || !PackageRuntime::current()->worker) {
            return HealthResult::ok('', ['reason' => 'idle']);
        }

        return HealthResult::fail('encoded modules do not run under the FrankenPHP worker', [
            'reason' => 'worker',
            'modules' => implode(', ', array_map(basename(...), $modules)),
        ]);
    }
}
