<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Modules\Handlers\BulkActivateModulesAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\Contracts\GateSession;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BulkActivateModulesOrderTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['audit_logs'];
    }

    /** @return iterable<string, array{list<string>}> */
    public static function selections(): iterable
    {
        yield 'dependent first' => [['ExampleAddon', 'Example']];
        yield 'dependency first' => [['Example', 'ExampleAddon']];
    }

    /** @param list<string> $selected */
    #[DataProvider('selections')]
    public function test_switching_on_a_module_with_the_one_it_requires_does_not_depend_on_the_selection_order(
        array $selected,
    ): void {
        $this->bootApp('/admin/modules');
        $statuses = ['Example' => ModuleManager::DISABLED, 'ExampleAddon' => ModuleManager::DISABLED];
        $activated = [];
        $this->fakeModules($statuses, $activated);

        $result = ( new BulkActivateModulesAction() )(PageContext::permissive(['selected' => $selected]));

        self::assertSame(['Example', 'ExampleAddon'], $activated);
        self::assertStringContainsString(
            (string) json_encode(__('admin-modules.messages.bulk_done', ['done' => 2, 'skipped' => 0])),
            (string) json_encode($result->operations()),
        );
    }

    /**
     * @param array<string, string> $statuses
     * @param list<string> $activated
     */
    private function fakeModules(array &$statuses, array &$activated): void
    {
        $manager = new class extends ModuleManager {
            /** @var array<string, string> */
            public array $statuses = [];

            public function __construct()
            {
            }

            public function issetModule(string $key): bool
            {
                return isset($this->statuses[$key]);
            }

            /** A fresh record on every call, as a refresh builds them. */
            public function getModule(string $key): ModuleInformation
            {
                $requires = ['flute' => '^2.0'] + ( $key === 'ExampleAddon' ? ['modules' => ['Example' => '*']] : [] );
                $module = new ModuleInformation(
                    (string) json_encode(['name' => $key, 'version' => '1.0.0', 'dependencies' => $requires]),
                    $key,
                );
                $module->status = $this->statuses[$key];

                return $module;
            }

            public function refreshModules(bool $filesChanged = true): void
            {
            }
        };
        $manager->statuses = &$statuses;

        $actions = new class extends ModuleActions {
            /** @var array<string, string> */
            public array $statuses = [];

            /** @var list<string> */
            public array $activated = [];

            public function __construct()
            {
            }

            public function activateModule(ModuleInformation $module, ?ModuleManager $moduleManager = null): bool
            {
                if ($this->statuses[$module->key] === ModuleManager::ACTIVE) {
                    throw new RuntimeException('Module already activated');
                }
                $this->statuses[$module->key] = ModuleManager::ACTIVE;
                $this->activated[] = $module->key;

                return true;
            }
        };
        $actions->statuses = &$statuses;
        $actions->activated = &$activated;

        $gate = new class implements GateSession {
            public function isLoggedIn(): bool
            {
                return true;
            }

            public function can(string $permission): bool
            {
                return true;
            }

            public function canOn(string $ability, object $record): bool
            {
                return true;
            }
        };

        app()->bind(ModuleManager::class, $manager);
        app()->bind(ModuleActions::class, $actions);
        app()->bind(AdminAuthorization::class, new AdminAuthorization($gate, new PolicyRegistry()));
    }
}
