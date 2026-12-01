<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;
use Flute\Core\Update\Package\IonCubePaths;
use Flute\Core\Update\Package\PackageRuntime;

final class IonCubeCheck implements HealthProbe
{
    public function key(): string
    {
        return 'ioncube.loader';
    }

    public function check(): HealthResult
    {
        $modules = IonCubePaths::encodedDirectories(path('app/Modules'));
        if ($modules === []) {
            return HealthResult::ok('no encoded modules', ['reason' => 'idle']);
        }

        if (!PackageRuntime::loaderLoaded()) {
            return HealthResult::fail('encoded modules are installed but the ionCube Loader is not loaded', [
                'reason' => 'missing',
                'modules' => implode(', ', array_map(basename(...), $modules)),
                'url' => IonCubeUnavailableException::DOCS_URL,
            ]);
        }

        $recommendation = IonCubePaths::currentRecommendation(path('app/Modules'));
        if ($recommendation !== null) {
            return HealthResult::warn('ioncube.loader.encoded_paths does not cover every encoded module', [
                'reason' => 'paths',
                'command' => $recommendation,
            ]);
        }

        return HealthResult::ok('', ['reason' => 'ok', 'version' => (string) PackageRuntime::loaderVersion()]);
    }
}
