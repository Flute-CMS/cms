<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerCardWithoutPlayerTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['roles', 'role_permissions', 'users', 'user_roles', 'audit_logs', 'user_action_logs'];
    }

    public function test_the_card_of_an_account_that_never_played_renders(): void
    {
        $this->bootApp('/admin/players')->get(DatabaseConnection::class)->getOrm();

        $account = new User();
        $account->name = 'PHPUnit Never Played';
        $account->email = 'phpunit_never_played_' . bin2hex(random_bytes(6)) . '@example.test';
        $account->verified = true;
        $account->approved = true;
        $account->save();
        orm()->getHeap()->clean();
        $this->signInAsBoss();
        app(AdminPanel::class)->initialize();

        $page = new PlayerCardPage();
        $ctx = PageContext::permissive([], ['user' => $account->id]);
        $page->actions($ctx);
        $html = app(ComponentRenderer::class)->render($page->schema($ctx));

        self::assertStringContainsString('PHPUnit Never Played', $html);
    }

    private function signInAsBoss(): void
    {
        $permission = Permission::query()->where(['name' => 'admin.boss'])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);

        $role = new Role();
        $role->name = 'phpunit_never_played_boss_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $admin = new User();
        $admin->name = 'PHPUnit Card Admin';
        $admin->email = 'phpunit_never_played_admin_' . bin2hex(random_bytes(6)) . '@example.test';
        $admin->verified = true;
        $admin->approved = true;
        $admin->save();
        $admin->addRole($role);
        $admin->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($admin);
    }
}
