<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Modules\Handlers\InstallModuleAction;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

final class InstallModuleActionTest extends FluteTestCase
{
    /** @var array<string, ModuleInformation> */
    private array $modules = [];

    /** @var list<string> */
    private array $calls = [];

    public function test_install_leaves_the_module_and_its_dependency_turned_on(): void
    {
        $this->module('Base', ModuleManager::NOTINSTALLED);
        $top = $this->module('Top', ModuleManager::NOTINSTALLED, ['Base']);

        $this->install($top);

        self::assertSame(['install:Base', 'activate:Base', 'install:Top', 'activate:Top'], $this->calls);
        self::assertSame(ModuleManager::ACTIVE, $this->modules['Top']->status);
    }

    public function test_a_module_installed_already_is_only_turned_on(): void
    {
        $this->install($this->module('Top', ModuleManager::DISABLED));

        self::assertSame(['activate:Top'], $this->calls);
    }

    /** @param list<string> $dependencies */
    private function module(string $key, string $status, array $dependencies = []): ModuleInformation
    {
        $module = new ModuleInformation('{"name":"' . $key . '"}', $key);
        $module->status = $status;
        $module->dependencies = ['flute' => '^2.0', 'modules' => array_fill_keys($dependencies, '>=1.0.0')];

        return $this->modules[$key] = $module;
    }

    private function install(ModuleInformation $module): void
    {
        $manager = $this->createStub(ModuleManager::class);
        $manager->method('issetModule')->willReturnCallback(fn(string $key): bool => isset($this->modules[$key]));
        $manager->method('getModule')->willReturnCallback(fn(string $key): ModuleInformation => $this->modules[$key]);

        $actions = $this->createStub(ModuleActions::class);
        $actions
            ->method('installModule')
            ->willReturnCallback(function (ModuleInformation $module): bool {
                $this->calls[] = 'install:' . $module->key;
                $module->status = ModuleManager::DISABLED;

                return true;
            });
        $actions
            ->method('activateModule')
            ->willReturnCallback(function (ModuleInformation $module): bool {
                $this->calls[] = 'activate:' . $module->key;
                $module->status = ModuleManager::ACTIVE;

                return true;
            });

        ( new ReflectionMethod(InstallModuleAction::class, 'verb') )->invoke(
            new InstallModuleAction(),
            $actions,
            $module,
            $manager,
        );
    }
}
