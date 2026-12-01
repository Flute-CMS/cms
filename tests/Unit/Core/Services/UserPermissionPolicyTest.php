<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\Concerns\UserService\HandlesUserPermissions;
use Flute\Tests\Support\FluteTestCase;

require_once __DIR__ . '/../../../../app/Core/Services/UserService.php';

final class UserPermissionPolicyTest extends FluteTestCase
{
    public function test_equal_priority_user_cannot_edit_peer(): void
    {
        $service = new TestUserPermissionService($this->user(1, 5));

        self::assertFalse($service->canEditUser($this->user(2, 5)));
    }

    public function test_lower_priority_user_cannot_edit_higher(): void
    {
        $service = new TestUserPermissionService($this->user(1, 4));

        self::assertFalse($service->canEditUser($this->user(2, 5)));
    }

    public function test_user_can_edit_self_and_lower_priority_user(): void
    {
        $currentUser = $this->user(1, 5);
        $service = new TestUserPermissionService($currentUser);

        self::assertTrue($service->canEditUser($currentUser));
        self::assertTrue($service->canEditUser($this->user(2, 4)));
    }

    public function test_boss_can_edit_any_user(): void
    {
        $service = new TestUserPermissionService($this->user(1, 1, ['admin.boss']));

        self::assertTrue($service->canEditUser($this->user(2, 99)));
    }

    public function test_higher_priority_non_boss_cannot_edit_a_boss_account(): void
    {
        $service = new TestUserPermissionService($this->user(1, 45, ['admin', 'admin.users']));

        self::assertFalse($service->canEditUser($this->user(2, 0, ['admin.boss'])));
    }

    public function test_higher_priority_actor_cannot_edit_a_user_holding_a_permission_it_lacks(): void
    {
        $service = new TestUserPermissionService($this->user(1, 45, ['admin', 'admin.users']));

        self::assertFalse($service->canEditUser($this->user(2, 40, ['admin.payments'])));
        self::assertTrue($service->canEditUser($this->user(3, 40, ['admin'])));
    }

    private function user(int $id, int $priority, array $permissions = []): User
    {
        $role = new Role();
        $role->priority = $priority;
        $role->permissions = array_map(static function (string $name): Permission {
            static $id = 1;

            $permission = new Permission();
            $permission->id = $id++;
            $permission->name = $name;

            return $permission;
        }, $permissions);

        $user = new User();
        $user->id = $id;
        $user->roles = [$role];

        return $user;
    }
}

final class TestUserPermissionService
{
    use HandlesUserPermissions;

    protected ?User $currentUser;
    protected ?array $permissionsCache = null;
    protected ?array $rolesCache = null;
    protected ?int $highestPriority = null;
    protected bool $permissionFailureLogged = false;
    protected bool $authFailureLogged = false;
    protected bool $triedToLogin = false;

    public function __construct(User $currentUser)
    {
        $this->currentUser = $currentUser;
    }

    public function isLoggedIn(): bool
    {
        return $this->currentUser !== null;
    }

    public function get(int $id, bool $fresh = false, array $with = []): ?User
    {
        return $this->currentUser;
    }
}
