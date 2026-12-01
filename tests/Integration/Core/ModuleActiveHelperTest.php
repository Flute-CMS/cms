<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleActiveHelperTest extends IntegrationTestCase
{
    public function test_only_a_switched_on_module_is_active(): void
    {
        $this->bootApp();
        $active = app(ModuleManager::class)->getActive();

        self::assertFalse(module_active('PhpunitSwitchable'));
        $active->put('PhpunitSwitchable', $active->first());
        self::assertTrue(module_active('PhpunitSwitchable'));
        $active->forget('PhpunitSwitchable');
        self::assertFalse(module_active('PhpunitSwitchable'));
    }

    #[Group('requires-modules')]
    public function test_a_module_on_disk_that_is_not_switched_on_is_not_active(): void
    {
        $this->bootApp();
        $modules = app(ModuleManager::class);
        $key = $modules->getModules()->keys()->first();
        if (!is_string($key)) {
            self::markTestSkipped('No module on disk.');
        }
        $modules->getActive()->forget($key);

        self::assertDirectoryExists(path('app/Modules/' . $key));
        self::assertFalse(module_active($key));
        self::assertFalse(module_active('Example'));
    }
}
