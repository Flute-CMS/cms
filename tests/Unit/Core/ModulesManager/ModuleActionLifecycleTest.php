<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Actions {
    function app(string $class): object
    {
        if ($class === \Flute\Core\Database\DatabaseConnection::class) {
            return new class() {
                public function forceRefreshSchemaDeferred(array $modules): void
                {
                    $GLOBALS['module_action_schema_refreshes'][] = $modules;
                }
            };
        }

        throw new \RuntimeException("Unexpected app lookup {$class}");
    }
}

namespace Flute\Core\ModulesManager\Actions\Concerns {
    function app(string $class): object
    {
        if ($class === \Flute\Core\Support\LifecycleLock::class) {
            return new \Flute\Core\Support\LifecycleLock(
                sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-test-lifecycle.lock',
            );
        }

        throw new \RuntimeException("Unexpected app lookup {$class}");
    }

    function path(string $relative): string
    {
        return $GLOBALS['module_action_base'] . $relative;
    }

    function __(string $key, array $replacements = []): string
    {
        return $key . ' ' . implode(',', $replacements);
    }
}

namespace Flute\Tests\Unit\Core\ModulesManager {
    use Flute\Core\ModulesManager\Actions\ModuleActivate;
    use Flute\Core\ModulesManager\Actions\ModuleDisable;
    use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
    use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
    use Flute\Core\ModulesManager\ModuleInformation;
    use Flute\Core\ModulesManager\ModuleManager;
    use Flute\Tests\Support\FluteTestCase;
    use Illuminate\Support\Collection;

    final class ModuleActionLifecycleTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            $GLOBALS['module_action_events'] = [];
            $GLOBALS['module_action_schema_refreshes'] = [];
            $GLOBALS['module_action_statuses'] = null;
            $GLOBALS['module_action_base'] = sys_get_temp_dir() . '/flute-lifecycle-' . bin2hex(random_bytes(4)) . '/';
            mkdir($GLOBALS['module_action_base'] . 'app/Modules', 0o755, true);
        }

        protected function tearDown(): void
        {
            $base = $GLOBALS['module_action_base'];
            foreach (glob($base . 'app/Modules/*/module.json') ?: [] as $file) {
                unlink($file);
                rmdir(dirname($file));
            }
            rmdir($base . 'app/Modules');
            rmdir($base . 'app');
            rmdir($base);
        }

        public function test_activate_dispatches_lifecycle_event_after_status_transition(): void
        {
            $module = $this->module('Demo', ModuleManager::DISABLED);
            $manager = $this->managerReturning($module);
            $action = new TestableModuleActivate();

            self::assertTrue($action->action($module, $manager));

            self::assertSame(['activated:Demo'], $GLOBALS['module_action_events']);
            self::assertSame([['Demo']], $GLOBALS['module_action_schema_refreshes']);
            self::assertSame(['activate:Demo'], $action->transitions);
        }

        public function test_activate_refuses_a_module_written_for_flute_1_and_changes_nothing(): void
        {
            $module = new ModuleInformation('{"name":"Demo","dependencies":{"flute":">=1.0.0"}}', 'Demo');
            $module->status = ModuleManager::DISABLED;
            $action = new TestableModuleActivate();

            try {
                $action->action($module, $this->managerReturning($module));
                self::fail('A Flute 1.x module was turned on.');
            } catch (ModuleNeedsAdaptationException) {
                self::assertSame([], $action->transitions);
                self::assertSame([], $GLOBALS['module_action_events']);
            }
        }

        public function test_disable_dispatches_lifecycle_event_after_status_transition(): void
        {
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            $manager = $this->managerReturning($module);
            $action = new TestableModuleDisable();

            self::assertTrue($action->action($module, $manager));

            self::assertSame(['disabled:Demo'], $GLOBALS['module_action_events']);
            self::assertSame(['disable:Demo'], $action->transitions);
        }

        public function test_disable_refuses_a_module_an_active_module_requires(): void
        {
            self::onDisk('Example', '{"name":"Example","dependencies":{"modules":{"Demo":"1.0"}}}');
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            $dependent = new ModuleInformation(
                '{"name":"Example","dependencies":{"modules":{"Demo":"1.0"}}}',
                'Example',
            );
            $dependent->status = ModuleManager::ACTIVE;
            $action = new TestableModuleDisable();

            try {
                $action->action($module, $this->managerReturning($module, [$module, $dependent]));
                self::fail('Disabling a required module must be refused.');
            } catch (ModuleDependencyException $e) {
                self::assertStringContainsString('Example', $e->getMessage());
            }

            self::assertSame([], $action->transitions);
            self::assertSame(ModuleManager::ACTIVE, $module->status);
        }

        public function test_disable_sees_a_dependent_switched_on_after_the_manager_was_loaded(): void
        {
            self::onDisk('Example', '{"name":"Example","dependencies":{"modules":{"Demo":"1.0"}}}');
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            $dependent = new ModuleInformation(
                '{"name":"Example","dependencies":{"modules":{"Demo":"1.0"}}}',
                'Example',
            );
            $dependent->status = ModuleManager::DISABLED;
            $GLOBALS['module_action_statuses'] = ['Demo' => ModuleManager::ACTIVE, 'Example' => ModuleManager::ACTIVE];
            $action = new TestableModuleDisable();

            $this->expectException(ModuleDependencyException::class);

            $action->action($module, $this->managerReturning($module, [$module, $dependent]));
        }

        public function test_disable_sees_a_dependent_installed_after_the_manager_was_loaded(): void
        {
            self::onDisk('Example', '{"name":"Example","dependencies":{"modules":{"Demo":"1.0"}}}');
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            $GLOBALS['module_action_statuses'] = ['Demo' => ModuleManager::ACTIVE, 'Example' => ModuleManager::ACTIVE];

            try {
                ( new TestableModuleDisable() )->action($module, $this->managerReturning($module, [$module]));
                self::fail('A dependent the manager has not seen must still hold the module on.');
            } catch (ModuleDependencyException $e) {
                self::assertStringContainsString('Example', $e->getMessage());
            }
        }

        /** Another process updated the dependent since this manager loaded it; the new version requires the module. */
        public function test_disable_reads_what_a_known_dependent_requires_now(): void
        {
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            $loaded = new ModuleInformation('{"name":"Example","version":"1.0"}', 'Example');
            $loaded->status = ModuleManager::ACTIVE;
            self::onDisk('Example', '{"name":"Example","version":"2.0","dependencies":{"modules":{"Demo":"1.0"}}}');

            $this->expectException(ModuleDependencyException::class);

            ( new TestableModuleDisable() )->action($module, $this->managerReturning($module, [$module, $loaded]));
        }

        public function test_an_active_module_whose_manifest_does_not_read_holds_the_module_on(): void
        {
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            self::onDisk('Example', '{"name":');
            $GLOBALS['module_action_statuses'] = ['Demo' => ModuleManager::ACTIVE, 'Example' => ModuleManager::ACTIVE];

            $this->expectException(ModuleDependencyException::class);

            ( new TestableModuleDisable() )->action($module, $this->managerReturning($module, [$module]));
        }

        public function test_disable_reads_the_target_status_under_the_lock(): void
        {
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            $GLOBALS['module_action_statuses'] = ['Demo' => ModuleManager::DISABLED];

            $this->expectExceptionMessage('Module already disabled');

            ( new TestableModuleDisable() )->action($module, $this->managerReturning($module, [$module]));
        }

        public function test_boot_shutdown_disables_a_required_module_anyway(): void
        {
            $module = $this->module('Demo', ModuleManager::ACTIVE);
            $dependent = new ModuleInformation(
                '{"name":"Example","dependencies":{"modules":{"Demo":"1.0"}}}',
                'Example',
            );
            $dependent->status = ModuleManager::ACTIVE;
            $action = new TestableModuleDisable(evenIfRequired: true);

            self::assertTrue($action->action($module, $this->managerReturning($module, [$module, $dependent])));
            self::assertSame(['disable:Demo'], $action->transitions);
        }

        private static function onDisk(string $key, string $json): void
        {
            mkdir($GLOBALS['module_action_base'] . 'app/Modules/' . $key);
            file_put_contents($GLOBALS['module_action_base'] . 'app/Modules/' . $key . '/module.json', $json);
        }

        private function module(string $key, string $status): ModuleInformation
        {
            $module = new ModuleInformation('{"name":"' . $key . '","dependencies":{"flute":"^2.0"}}', $key);
            $module->status = $status;

            return $module;
        }

        /** @param list<ModuleInformation> $active */
        private function managerReturning(ModuleInformation $module, array $active = []): ModuleManager
        {
            $manager = $this
                ->getMockBuilder(ModuleManager::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['getModule', 'getModuleDependencies', 'getModules'])
                ->getMock();

            $manager->method('getModule')->with($module->key)->willReturn($module);
            $GLOBALS['module_action_statuses'] ??= array_column(
                array_map(static fn(ModuleInformation $m) => ['k' => $m->key, 's' => $m->status], [
                    $module,
                    ...$active,
                ]),
                's',
                'k',
            );
            $manager
                ->method('getModules')
                ->willReturn(new Collection(array_column(
                    array_map(static fn(ModuleInformation $m) => ['k' => $m->key, 'm' => $m], $active),
                    'm',
                    'k',
                )));

            return $manager;
        }
    }

    final class TestableModuleActivate extends ModuleActivate
    {
        public array $transitions = [];

        protected function checkModuleDependencies(ModuleInformation $module): void
        {
        }

        protected function activate(ModuleInformation $moduleInformation): void
        {
            $this->transitions[] = 'activate:' . $moduleInformation->key;
            $moduleInformation->status = ModuleManager::ACTIVE;
        }

        protected function e(ModuleInformation $moduleInformation): void
        {
            $GLOBALS['module_action_events'][] = 'activated:' . $moduleInformation->key;
        }

        protected function flushCompiledTranslations(): void
        {
        }
    }

    final class TestableModuleDisable extends ModuleDisable
    {
        public array $transitions = [];

        protected function currentStatuses(): array
        {
            return $GLOBALS['module_action_statuses'];
        }

        protected function disable(ModuleInformation $moduleInformation): void
        {
            $this->transitions[] = 'disable:' . $moduleInformation->key;
            $moduleInformation->status = ModuleManager::DISABLED;
        }

        protected function e(ModuleInformation $moduleInformation): void
        {
            $GLOBALS['module_action_events'][] = 'disabled:' . $moduleInformation->key;
        }

        protected function flushCompiledTranslations(): void
        {
        }
    }
}
