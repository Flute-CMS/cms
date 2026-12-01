<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Platform\Update\PackageDependencies;
use Flute\Core\Update\Updaters\ModuleCompatibilityChecker;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

final class PackageDependenciesTest extends TestCase
{
    /** @var list<string> */
    private array $done = [];

    public function test_an_absent_module_is_fetched_and_turned_on(): void
    {
        self::assertNull($this->ensure([], ['rewards' => '>=1.0.0'], ['ok' => true, 'message' => '']));
        self::assertSame(['install rewards', 'activate Rewards'], $this->done);
    }

    public function test_an_active_module_of_a_fitting_version_is_left_alone(): void
    {
        self::assertNull($this->ensure([$this->module('3.0.0', ModuleManager::ACTIVE)], ['rewards' => '>=1.0.0']));
        self::assertSame([], $this->done);
    }

    public function test_an_old_module_is_updated(): void
    {
        $this->ensure(
            [$this->module('1.0.0', ModuleManager::ACTIVE)],
            ['rewards' => '>=2.0.0'],
            [
                'ok' => true,
                'message' => '',
            ],
        );
        self::assertSame(['update rewards'], $this->done);
    }

    public function test_a_package_still_being_built_is_waited_for(): void
    {
        $waiting = ['ok' => false, 'message' => 'preparing', 'retry_after' => 2];
        self::assertSame($waiting, $this->ensure([], ['rewards' => '>=1.0.0'], $waiting));
        self::assertSame(['install rewards'], $this->done);
    }

    public function test_an_update_leaves_a_module_the_admin_turned_off(): void
    {
        $this->ensure([$this->module('3.0.0', ModuleManager::DISABLED)], ['rewards' => '>=1.0.0'], [], false);
        self::assertSame([], $this->done);
    }

    private function module(string $version, string $status): ModuleInformation
    {
        $module = ( new \ReflectionClass(ModuleInformation::class) )->newInstanceWithoutConstructor();
        $module->key = 'Rewards';
        $module->version = $version;
        $module->status = $status;
        $module->dependencies = ['flute' => '^2.0'];

        return $module;
    }

    private function ensure(array $onSite, array $needs, array $answer = [], bool $enable = true): ?array
    {
        $modules = new Collection($onSite);
        $manager = $this->createStub(ModuleManager::class);
        $manager
            ->method('getModules')
            ->willReturnCallback(static function () use (&$modules) {
                return $modules;
            });
        $manager->method('issetModule')->willReturn(true);
        $actions = $this->createStub(ModuleActions::class);
        $actions
            ->method('activateModule')
            ->willReturnCallback(function (ModuleInformation $module): bool {
                $this->done[] = 'activate ' . $module->key;

                return true;
            });

        return ( new PackageDependencies($manager, $actions, new ModuleCompatibilityChecker()) )->ensure(
            $needs,
            function (string $slug, string $action) use (&$modules, $answer): array {
                $this->done[] = $action . ' ' . $slug;
                if ($action === 'install' && ( $answer['ok'] ?? false )) {
                    $modules = new Collection([$this->module('3.0.0', ModuleManager::DISABLED)]);
                }

                return $answer;
            },
            $enable,
        );
    }
}
