<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\ApiKey\Handlers\RegenerateApiKeyAction;
use Flute\Admin\Packages\ApiKey\Handlers\SaveApiKeyAction;
use Flute\Admin\Packages\ApiKey\Handlers\UpdateApiKeyAction;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyPermissions;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A key acts with its owner's rank: the one who minted or regenerated it, never an editor. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiKeyOwnerTest extends IntegrationTestCase
{
    public function test_minting_and_regenerating_set_the_owner_and_editing_keeps_it(): void
    {
        $app = $this->bootApp('/admin/api-keys', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $prefix = 'phpunit_key_owner_' . bin2hex(random_bytes(3)) . '_';
        $boss = $this->admin($prefix . 'boss', 900_002, ['admin.boss']);
        $low = $this->admin($prefix . 'low', 900_001, ['admin.roles']);

        try {
            user()->setCurrentUser($boss, announce: false);
            $app->get(AdminPanel::class)->initialize();
            ( new SaveApiKeyAction() )(PageContext::permissive([
                'name' => $prefix . 'key',
                'permissions' => ['admin.boss', 'admin.roles'],
                'access' => 'read',
            ]));
            $key = ApiKey::findOne(['name' => $prefix . 'key']);
            self::assertSame($boss->id, $key->ownerId);

            user()->setCurrentUser($low, announce: false);
            ( new UpdateApiKeyAction() )(PageContext::permissive([
                'id' => $key->id,
                'name' => $prefix . 'key',
                'permissions' => ['admin.roles'],
                'access' => 'read',
            ]));
            self::assertSame($boss->id, ApiKey::findByPK($key->id)->ownerId, 'an edit does not hand the rank over');

            user()->setCurrentUser($boss, announce: false);
            ( new UpdateApiKeyAction() )(PageContext::permissive([
                'id' => $key->id,
                'name' => $prefix . 'key',
                'permissions' => ['admin.boss', 'admin.roles'],
                'access' => 'read',
            ]));
            user()->setCurrentUser($low, announce: false);
            ( new RegenerateApiKeyAction() )(PageContext::permissive(['id' => $key->id]));
            $key = ApiKey::findByPK($key->id);
            self::assertSame($low->id, $key->ownerId);
            self::assertSame(['admin.roles'], ApiKeyPermissions::selected($key), 'only what the new owner holds');
        } finally {
            user()->clearCurrentUser();
            db()->delete('api_keys', ['name' => ['LIKE' => $prefix . '%']])->run();
            db()->delete('users', ['name' => ['LIKE' => $prefix . '%']])->run();
            db()->delete('roles', ['name' => ['LIKE' => $prefix . '%']])->run();
        }
    }

    /** @param list<string> $permissions */
    private function admin(string $name, int $rank, array $permissions): User
    {
        $role = new Role();
        $role->name = $name;
        $role->priority = $rank;
        foreach ($permissions as $permission) {
            $role->addPermission(Permission::findOne(['name' => $permission]));
        }
        $role->saveOrFail();
        $user = new User();
        $user->name = $name;
        $user->email = $name . '@example.test';
        $user->addRole($role);
        $user->saveOrFail();

        return $user;
    }
}
