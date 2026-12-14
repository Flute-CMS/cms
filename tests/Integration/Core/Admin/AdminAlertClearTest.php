<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Dashboard\Services\AttentionService;
use Flute\Admin\Services\AdminAlertScanner;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Update\Services\UpdateService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * An admin who cleared the bell must not get the same alert back on the next scan; a changed or a new one still comes.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminAlertClearTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['notifications', 'role_permissions'];
    }

    public function test_a_cleared_alert_stays_cleared_until_it_changes(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $state = storage_path('app/admin-alerts.' . CacheKeys::database() . '.json');
        @unlink($state);

        $attention = new class extends AttentionService {
            /** @var list<array<string, mixed>> */
            public array $list = [];

            public function getItems(): array
            {
                return $this->list;
            }
        };
        $app->getContainer()->set(AttentionService::class, $attention);
        $app->getContainer()->set(UpdateService::class, new class extends UpdateService {
            public function getAvailableUpdates(): array
            {
                return [];
            }
        });

        // The site's own admins leave the recipients for the test, or their rows would stand in for the cleared one.
        $caps = array_map(
            static fn(string $name): int => (int) Permission::findOne(['name' => $name])?->id,
            ['admin', 'admin.boss'],
        );
        $this->setAside(
            'role_permissions',
            ['permission_id' => ['IN' => new Parameter($caps)]],
            'permission_id',
            (int) Permission::findOne(['name' => 'admin.notifications'])?->id,
        );

        try {
            $admin = $this->admin();
            $scanner = new AdminAlertScanner();

            $attention->list = [['key' => 'example_phpunit', 'count' => 1, 'url' => '/admin']];
            $scanner->scan(true);
            self::assertSame(1, $this->rows($admin, 'example_phpunit'));

            user()->setCurrentUser($admin);
            notification()->clear();
            $scanner->scan(true);
            self::assertSame(0, $this->rows($admin, 'example_phpunit'), 'a cleared alert is not recreated');

            $attention->list = [['key' => 'example_phpunit', 'count' => 2, 'url' => '/admin']];
            $scanner->scan(true);
            self::assertSame(1, $this->rows($admin, 'example_phpunit'), 'a changed count arrives');

            $attention->list[] = ['key' => 'example_phpunit_next', 'count' => 1, 'url' => '/admin'];
            $scanner->scan(true);
            self::assertSame(1, $this->rows($admin, 'example_phpunit_next'), 'a new signal arrives');
            self::assertSame(1, $this->rows($admin, 'example_phpunit'), 'the unchanged one is not sent twice');

            @unlink($state);
            $scanner->scan(true);
            self::assertSame(1, $this->rows($admin, 'example_phpunit'), 'without the file the feed still answers');

            notification()->clear();
            $attention->list = [];
            $scanner->scan(true);
            $attention->list = [['key' => 'example_phpunit', 'count' => 2, 'url' => '/admin']];
            $scanner->scan(true);
            self::assertSame(
                1,
                $this->rows($admin, 'example_phpunit'),
                'a signal that went away and came back arrives',
            );
        } finally {
            user()->clearCurrentUser();
            foreach ($this->ownRows('roles', 'id')->fetchAll() as $row) {
                db()->delete('role_permissions', ['role_id' => (int) $row['id']])->run();
                db()->delete('user_roles', ['role_id' => (int) $row['id']])->run();
            }
            @unlink($state);
        }
    }

    private function rows(User $user, string $key): int
    {
        return db()
            ->select('id')
            ->from('notifications')
            ->where('user_id', $user->id)
            ->where('extra_data', 'LIKE', '%"admin-dashboard.attention.' . $key . '"%')
            ->count();
    }

    private function admin(): User
    {
        $permission = Permission::findOne(['name' => 'admin']);
        self::assertInstanceOf(Permission::class, $permission);

        $role = new Role();
        $role->name = 'phpunit_alerts_' . bin2hex(random_bytes(3));
        $role->priority = 1_000_002;
        $role->addPermission($permission);
        $role->saveOrFail();

        $user = new User();
        $user->name = 'PHPUnit Alerts';
        $user->email = 'phpunit_alerts_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->addRole($role);
        $user->saveOrFail();

        return $user;
    }
}
