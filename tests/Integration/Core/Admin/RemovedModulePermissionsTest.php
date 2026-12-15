<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\Packages\Roles\Support\RoleWriter;
use Flute\Admin\UI\Support\PickerSources;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\ServiceProviders\AuthorizationServiceProvider;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A removed module leaves its permission rows behind so a reinstall returns the grants: the admin never sees them,
 * and a save of what the admin does see keeps them.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RemovedModulePermissionsTest extends IntegrationTestCase
{
    private const NAME = 'example.removed_phpunit';

    protected static function ownedTables(): array
    {
        return ['permissions'];
    }

    public function test_a_permission_outside_the_registry_is_hidden_and_survives_a_save(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        try {
            $removed = new Permission();
            $removed->name = self::NAME;
            $removed->desc = self::NAME;
            $removed->saveOrFail();

            $boss = Permission::findOne(['name' => 'admin.boss']);
            self::assertInstanceOf(Permission::class, $boss);

            $role = new Role();
            $role->name = 'phpunit_removed_' . bin2hex(random_bytes(3));
            $role->priority = 1_000_001;
            $role->addPermission($boss);
            $role->addPermission($removed);
            $role->saveOrFail();

            $user = new User();
            $user->name = 'PHPUnit Removed';
            $user->email = 'phpunit_removed_' . bin2hex(random_bytes(3)) . '@example.test';
            $user->verified = true;
            $user->approved = true;
            $user->addRole($role);
            $user->saveOrFail();
            user()->setCurrentUser($user);

            self::assertStringNotContainsString(
                self::NAME,
                (string) json_encode(( new PermissionCatalogPresenter() )->forRole($role)),
            );
            self::assertNotContains(self::NAME, array_column(PickerSources::options('permissions'), 'value'));

            ( new RoleWriter() )->syncPermissions($role, ['admin.boss']);
            $role->saveOrFail();

            $held = db()
                ->select('permission_id')
                ->from('role_permissions')
                ->where('role_id', $role->id)
                ->where('permission_id', $removed->id)
                ->fetchAll();
            self::assertCount(1, $held, 'the grant waits for the module to come back');
        } finally {
            user()->clearCurrentUser();
            foreach ($this->ownRows('roles', 'id')->fetchAll() as $row) {
                db()->delete('role_permissions', ['role_id' => (int) $row['id']])->run();
                db()->delete('user_roles', ['role_id' => (int) $row['id']])->run();
            }
        }
    }

    public function test_boot_leaves_the_catalog_alone_until_the_site_is_installed(): void
    {
        $container = $this->bootApp()->getContainer();
        $stamp = storage_path('app/permission-catalog.' . CacheKeys::database());
        @unlink($stamp);

        config()->set('installer.finished', false);
        ( new AuthorizationServiceProvider() )->boot($container);
        self::assertFileDoesNotExist($stamp);

        config()->set('installer.finished', true);
        ( new AuthorizationServiceProvider() )->boot($container);
        self::assertFileExists($stamp);
    }
}
