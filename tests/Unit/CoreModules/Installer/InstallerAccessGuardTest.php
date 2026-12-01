<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Controllers\GuardsInstaller;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;

final class InstallerAccessGuardTest extends FluteTestCase
{
    public function test_public_clients_can_open_installer_without_setup_token(): void
    {
        $guard = new class {
            use GuardsInstaller {
                guardInstallerAccess as public guard;
            }
        };
        $request = FluteRequest::create('/install', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.10']);

        self::assertNull($guard->guard($request));
    }
}
