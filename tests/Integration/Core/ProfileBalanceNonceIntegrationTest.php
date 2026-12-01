<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Controllers\ProfileAdminActionsController;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileBalanceNonceIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    private ?int $roleId = null;

    protected function tearDown(): void
    {
        foreach ($this->users as $id) {
            db()->delete('balance_histories', ['user_id' => $id])->run();
            db()->delete('user_roles', ['user_id' => $id])->run();
            db()->delete('users', ['id' => $id])->run();
        }
        if ($this->roleId !== null) {
            db()->delete('role_permissions', ['role_id' => $this->roleId])->run();
            db()->delete('roles', ['id' => $this->roleId])->run();
        }
        parent::tearDown();
    }

    public function test_a_repeated_post_of_one_form_changes_the_balance_once(): void
    {
        $this->bootApp('/api/profile/1/add-balance', 'POST')->get(DatabaseConnection::class)->getOrm();
        $target = $this->user();
        $admin = $this->user();

        $role = new Role();
        $role->name = 'phpunit_balance_' . bin2hex(random_bytes(3));
        $role->priority = 100;
        $role->save();
        $this->roleId = $role->id;
        foreach (['admin.users', 'admin.payments'] as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            if (!$permission instanceof Permission) {
                $permission = new Permission();
                $permission->name = $permission->desc = $name;
                $permission->save();
            }
            $role->addPermission($permission);
        }
        $role->save();
        $admin->addRole($role);
        $admin->save();
        user()->clearCurrentUser();
        user()->setCurrentUser($admin);

        $controller = new ProfileAdminActionsController();
        $nonce = bin2hex(random_bytes(12));
        request()->request->replace(['amount' => '25', 'nonce' => $nonce]);
        $controller->addBalance(request(), $target->id);
        $controller->addBalance(request(), $target->id);
        self::assertSame(25.0, $this->balance($target));

        request()->request->replace(['amount' => '10', 'nonce' => bin2hex(random_bytes(12))]);
        $controller->removeBalance(request(), $target->id);
        $controller->removeBalance(request(), $target->id);
        self::assertSame(15.0, $this->balance($target));
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Balance';
        $user->email = 'phpunit_balance_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();
        $this->users[] = $user->id;

        return $user;
    }

    private function balance(User $user): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $user->id)->run()->fetchColumn(), 2);
    }
}
