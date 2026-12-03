<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\Policies\RolePolicy;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\FakePermissionService;

require_once __DIR__ . '/../../../../app/Core/Services/UserService.php';

final class RolePolicyTest extends FluteTestCase
{
    public function test_actor_can_manage_lower_priority_role(): void
    {
        $actor = $this->user(1, 5);
        $policy = new RolePolicy(new FakePermissionService($actor));

        self::assertTrue($policy->update($actor, $this->role(4)));
        self::assertTrue($policy->delete($actor, $this->role(4)));
        self::assertTrue($policy->reorder($actor, $this->role(0)));
    }

    public function test_actor_manages_only_roles_below_their_priority(): void
    {
        $actor = $this->user(1, 5);
        $policy = new RolePolicy(new FakePermissionService($actor));

        self::assertFalse($policy->update($actor, $this->role(5)));
        self::assertTrue($policy->update($actor, $this->role(4)));
    }

    public function test_actor_is_denied_managing_higher_priority_role(): void
    {
        $actor = $this->user(1, 5);
        $policy = new RolePolicy(new FakePermissionService($actor));

        self::assertFalse($policy->update($actor, $this->role(6)));
        self::assertFalse($policy->delete($actor, $this->role(99)));
    }

    public function test_boss_actor_can_manage_any_role(): void
    {
        $actor = $this->user(1, 1, ['admin.boss']);
        $policy = new RolePolicy(new FakePermissionService($actor));

        self::assertTrue($policy->update($actor, $this->role(99)));
        self::assertTrue($policy->delete($actor, $this->role(99)));
    }

    public function test_non_boss_cannot_delete_a_lower_role_holding_a_permission_it_lacks(): void
    {
        $actor = $this->user(1, 45, ['admin', 'admin.roles']);
        $policy = new RolePolicy(new FakePermissionService($actor));

        self::assertFalse($policy->delete($actor, $this->role(0, ['admin.boss'])));
        self::assertFalse($policy->delete($actor, $this->role(10, ['admin.payments'])));
        self::assertTrue($policy->delete($actor, $this->role(10, ['admin.roles'])));
    }

    public function test_non_boss_cannot_reorder_a_lower_role_holding_a_permission_it_lacks(): void
    {
        $actor = $this->user(1, 45, ['admin', 'admin.roles']);
        $policy = new RolePolicy(new FakePermissionService($actor));

        self::assertFalse($policy->reorder($actor, $this->role(10, ['admin.payments'])));
        self::assertTrue($policy->reorder($actor, $this->role(10, ['admin.roles'])));
    }

    public function test_non_role_record_is_denied(): void
    {
        $actor = $this->user(1, 99);
        $policy = new RolePolicy(new FakePermissionService($actor));

        self::assertFalse($policy->update($actor, new \stdClass()));
    }

    public function test_actor_other_than_current_user_is_denied(): void
    {
        $currentUser = $this->user(1, 99);
        $policy = new RolePolicy(new FakePermissionService($currentUser));
        $otherActor = $this->user(3, 99);

        self::assertFalse($policy->update($otherActor, $this->role(1)));
    }

    /** @param list<string> $permissions */
    private function role(int $priority, array $permissions = []): Role
    {
        $role = new Role();
        $role->priority = $priority;
        $role->permissions = array_map(static function (string $name): Permission {
            $permission = new Permission();
            $permission->name = $name;

            return $permission;
        }, $permissions);

        return $role;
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
