<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\FluteTestCase;

final class ModuleDependencyInstallerTest extends FluteTestCase
{
    /** @var array<string, ModuleInformation> */
    private array $modules = [];

    /** @var list<string> */
    private array $calls = [];

    public function test_pending_lists_dependencies_deepest_first_and_skips_running_ones(): void
    {
        $this->module('Base', ModuleManager::NOTINSTALLED);
        $this->module('Middle', ModuleManager::DISABLED, ['Base']);
        $this->module('Running', ModuleManager::ACTIVE);
        $top = $this->module('Top', ModuleManager::NOTINSTALLED, ['Middle', 'Running', 'Base']);

        self::assertSame(['Base', 'Middle'], $this->installer()->pending($top));
    }

    public function test_ensure_installs_then_turns_on_each_dependency_in_order(): void
    {
        $this->module('Base', ModuleManager::NOTINSTALLED);
        $this->module('Middle', ModuleManager::DISABLED, ['Base']);
        $top = $this->module('Top', ModuleManager::NOTINSTALLED, ['Middle']);

        $this->installer()->ensure($top);

        self::assertSame(['install:Base', 'activate:Base', 'activate:Middle'], $this->calls);
    }

    public function test_ensure_touches_nothing_when_a_dependency_is_not_on_disk(): void
    {
        $this->module('Base', ModuleManager::NOTINSTALLED);
        $top = $this->module('Top', ModuleManager::NOTINSTALLED, ['Base', 'Elsewhere']);

        try {
            $this->installer()->ensure($top);
            self::fail('Expected a dependency exception');
        } catch (ModuleDependencyException $e) {
            self::assertStringContainsString('Elsewhere', $e->getMessage());
        }

        self::assertSame([], $this->calls);
    }

    public function test_ensure_turns_on_no_dependency_of_a_module_written_for_flute_1(): void
    {
        $this->module('Base', ModuleManager::NOTINSTALLED);
        $top = $this->module('Top', ModuleManager::NOTINSTALLED, ['Base']);
        $top->dependencies['flute'] = '>=1.0.0';

        try {
            $this->installer()->ensure($top);
            self::fail('A Flute 1.x module had its dependencies switched on.');
        } catch (ModuleNeedsAdaptationException) {
            self::assertSame([], $this->calls);
        }
    }

    public function test_a_dependency_cycle_does_not_loop(): void
    {
        $this->module('Left', ModuleManager::NOTINSTALLED, ['Right']);
        $right = $this->module('Right', ModuleManager::NOTINSTALLED, ['Left']);

        self::assertSame(['Left'], $this->installer()->pending($right));
    }

    /** @param list<string> $dependencies */
    private function module(string $key, string $status, array $dependencies = []): ModuleInformation
    {
        $module = new ModuleInformation('{"name":"' . $key . '"}', $key);
        $module->status = $status;
        $module->dependencies = ['flute' => '^2.0', 'modules' => array_fill_keys($dependencies, '>=1.0.0')];

        return $this->modules[$key] = $module;
    }

    private function installer(): ModuleDependencyInstaller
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

        return new ModuleDependencyInstaller($manager, $actions);
    }
}
