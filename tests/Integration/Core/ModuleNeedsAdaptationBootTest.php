<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencies;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleNeedsAdaptationBootTest extends IntegrationTestCase
{
    private const LEGACY = 'ExampleLegacy';

    private const READY = 'ExampleReady';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();

        $this->fixture(self::LEGACY, '>=1.0.0');
        $this->fixture(self::READY, '^2.0');
        $this->forgetModuleCaches();
    }

    protected function tearDown(): void
    {
        foreach ([self::LEGACY, self::READY] as $key) {
            exec('rm -rf ' . escapeshellarg(path('app/Modules/' . $key)));
            Module::findOne(['key' => $key])?->delete();
        }
        $this->forgetModuleCaches();

        parent::tearDown();
    }

    public function test_an_active_1_x_module_is_switched_off_for_good_and_never_boots_while_a_2_0_one_does(): void
    {
        // A warm dependency hash that still vouches for both must not let the 1.x module through.
        cache()->set('modules.dependencies.hash', md5(self::LEGACY . "@1.0.0\n" . self::READY . '@1.0.0'), 3600);

        $this->freshManager()->initialize();

        self::assertArrayNotHasKey(self::LEGACY, $GLOBALS['example_booted'] ?? []);
        self::assertArrayHasKey(self::READY, $GLOBALS['example_booted'] ?? []);
        self::assertSame(ModuleManager::DISABLED, Module::findOne(['key' => self::LEGACY])?->status);
        self::assertSame(ModuleManager::ACTIVE, Module::findOne(['key' => self::READY])?->status);

        $this->forgetModuleCaches();
        $again = $this->freshManager();
        $again->initialize();

        self::assertFalse($again->getActive()->has(self::LEGACY));
        self::assertSame(ModuleManager::DISABLED, $again->getModule(self::LEGACY)->status);
    }

    public function test_turning_on_a_1_x_module_is_refused_and_leaves_it_off(): void
    {
        $manager = $this->freshManager();
        $manager->initialize();

        try {
            app(ModuleActions::class)->activateModule($manager->getModule(self::LEGACY), $manager);
            self::fail('A Flute 1.x module was turned on.');
        } catch (ModuleNeedsAdaptationException $e) {
            self::assertStringContainsString('modules/adapting-to-2-0', $e->getMessage());
        }

        self::assertSame(ModuleManager::DISABLED, Module::findOne(['key' => self::LEGACY])?->status);
    }

    public function test_a_1_x_module_whose_installer_no_longer_loads_can_still_be_deleted(): void
    {
        $key = self::LEGACY;
        file_put_contents(path("app/Modules/{$key}/Installer.php"), <<<PHP
            <?php

            namespace Flute\\Modules\\{$key};

            final class Installer extends \\Flute\\Core\\Support\\GoneInFlute2Installer
            {
            }
            PHP);
        $manager = $this->freshManager();
        $manager->initialize();

        self::assertTrue(app(ModuleActions::class)->uninstallModule($manager->getModule($key), $manager));

        self::assertNull(Module::findOne(['key' => $key]));
        self::assertDirectoryDoesNotExist(path('app/Modules/' . $key));
    }

    private function fixture(string $key, string $flute): void
    {
        $root = path('app/Modules/' . $key);
        mkdir($root . '/Providers', 0o775, true);
        file_put_contents($root . '/module.json', json_encode([
            'name' => $key,
            'version' => '1.0.0',
            'providers' => ["Flute\\Modules\\{$key}\\Providers\\{$key}Provider"],
            'dependencies' => ['flute' => $flute],
        ]));
        file_put_contents($root . "/Providers/{$key}Provider.php", <<<PHP
            <?php

            namespace Flute\\Modules\\{$key}\\Providers;

            final class {$key}Provider extends \\Flute\\Core\\Support\\ModuleServiceProvider
            {
                public function register(\\DI\\Container \$container): void
                {
                    \$GLOBALS['example_booted']['{$key}'] = true;
                }

                public function boot(\\DI\\Container \$container): void
                {
                }
            }
            PHP);

        $row = Module::findOne(['key' => $key]) ?? new Module();
        $row->key = $key;
        $row->name = $key;
        $row->description = '';
        $row->status = ModuleManager::ACTIVE;
        $row->saveOrFail();
    }

    private function freshManager(): ModuleManager
    {
        $manager = new ModuleManager(app(ModuleDependencies::class), app(EventDispatcher::class));
        app()->getContainer()->set(ModuleManager::class, $manager);

        return $manager;
    }

    private function forgetModuleCaches(): void
    {
        foreach ([
            'flute.modules.json',
            'flute.modules.collection',
            CacheKeys::modulesAllDb(),
            'modules.dependencies.hash',
        ] as $key) {
            cache()->delete($key);
        }
    }
}
