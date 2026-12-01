<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\Policies\UserPolicy;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\FakePermissionService;

require_once __DIR__ . '/../../../../app/Core/Services/UserService.php';

final class UserPolicyTest extends FluteTestCase
{
    public function test_higher_priority_actor_can_edit_and_delete_lower_priority_user(): void
    {
        $actor = $this->user(1, 5);
        $policy = new UserPolicy(new FakePermissionService($actor));
        $target = $this->user(2, 4);

        self::assertTrue($policy->edit($actor, $target));
        self::assertTrue($policy->delete($actor, $target));
    }

    public function test_equal_priority_actor_is_denied_a_peer(): void
    {
        $actor = $this->user(1, 5);
        $policy = new UserPolicy(new FakePermissionService($actor));
        $target = $this->user(2, 5);

        self::assertFalse($policy->edit($actor, $target));
        self::assertFalse($policy->delete($actor, $target));
        self::assertTrue($policy->edit($actor, $this->user(3, 4)));
    }

    public function test_lower_priority_actor_is_denied(): void
    {
        $actor = $this->user(1, 3);
        $policy = new UserPolicy(new FakePermissionService($actor));
        $target = $this->user(2, 5);

        self::assertFalse($policy->edit($actor, $target));
        self::assertFalse($policy->delete($actor, $target));
    }

    public function test_actor_can_edit_self(): void
    {
        $actor = $this->user(1, 5);
        $policy = new UserPolicy(new FakePermissionService($actor));

        self::assertTrue($policy->edit($actor, $actor));
    }

    public function test_boss_actor_can_edit_any_user(): void
    {
        $actor = $this->user(1, 1, ['admin.boss']);
        $policy = new UserPolicy(new FakePermissionService($actor));

        self::assertTrue($policy->edit($actor, $this->user(2, 99)));
        self::assertTrue($policy->delete($actor, $this->user(2, 99)));
    }

    public function test_non_user_record_is_denied(): void
    {
        $actor = $this->user(1, 99);
        $policy = new UserPolicy(new FakePermissionService($actor));

        self::assertFalse($policy->edit($actor, new \stdClass()));
    }

    public function test_actor_other_than_current_user_is_denied(): void
    {
        $currentUser = $this->user(1, 99);
        $policy = new UserPolicy(new FakePermissionService($currentUser));
        $otherActor = $this->user(3, 99);

        self::assertFalse($policy->edit($otherActor, $this->user(2, 1)));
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
