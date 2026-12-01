<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\ModulesManager\Actions\ModuleDisable;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleLifecycleStatusesTest extends IntegrationTestCase
{
    private const KEY = 'ZzStatuses';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();
    }

    protected function tearDown(): void
    {
        db()->delete('modules', ['key' => self::KEY])->run();
        parent::tearDown();
    }

    public function test_a_status_another_process_wrote_after_the_manager_loaded_is_seen(): void
    {
        app(ModuleManager::class)->getActive();
        db()
            ->insert('modules')
            ->values([
                'key' => self::KEY,
                'name' => self::KEY,
                'status' => ModuleManager::ACTIVE,
                'created_at' => date('Y-m-d H:i:s'),
            ])
            ->run();

        $action = new class extends ModuleDisable {
            public function statuses(): array
            {
                return $this->currentStatuses();
            }
        };

        self::assertSame(ModuleManager::ACTIVE, $action->statuses()[self::KEY] ?? null);
        self::assertFalse(app(ModuleManager::class)->getActive()->has(self::KEY));
    }
}
