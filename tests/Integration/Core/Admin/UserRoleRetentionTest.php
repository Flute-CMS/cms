<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\User\Support\UserRoleAssigner;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserRoleRetentionTest extends IntegrationTestCase
{
    public function test_a_role_the_actor_cannot_assign_survives_an_empty_selection(): void
    {
        $this->bootApp();
        $users = [];
        $roles = [];

        try {
            $roles[] = $actorRole = $this->role(45, ['admin', 'admin.users']);
            $roles[] = $bossRole = $this->role(0, ['admin.boss']);
            $roles[] = $plainRole = $this->role(10, ['admin']);
            $users[] = $actor = $this->user([$actorRole]);
            $users[] = $target = $this->user([$bossRole, $plainRole]);

            user()->clearCurrentUser();
            user()->setCurrentUser($actor);

            ( new UserRoleAssigner() )->handleRoles($target, []);

            $kept = array_map(static fn(Role $role): int => $role->id, User::findByPK($target->id)->roles);
            self::assertSame([$bossRole->id], $kept);
        } finally {
            user()->clearCurrentUser();
            foreach ($users as $user) {
                User::findByPK($user->id)?->delete();
            }
            foreach ($roles as $role) {
                Role::findByPK($role->id)?->delete();
            }
        }
    }

    public function test_only_a_role_below_the_actors_own_priority_can_be_granted(): void
    {
        $this->bootApp();
        $users = [];
        $roles = [];

        try {
            $roles[] = $actorRole = $this->role(45, ['admin', 'admin.users']);
            $roles[] = $below = $this->role(44, ['admin']);
            $roles[] = $same = $this->role(45, ['admin']);
            $roles[] = $above = $this->role(46, ['admin']);
            $users[] = $actor = $this->user([$actorRole]);
            $users[] = $target = $this->user([]);

            user()->clearCurrentUser();
            user()->setCurrentUser($actor);

            ( new UserRoleAssigner() )->handleRoles($target, [$below->id, $same->id, $above->id]);

            $granted = array_map(static fn(Role $role): int => $role->id, User::findByPK($target->id)->roles);
            self::assertSame([$below->id], $granted);
        } finally {
            user()->clearCurrentUser();
            foreach ($users as $user) {
                User::findByPK($user->id)?->delete();
            }
            foreach ($roles as $role) {
                Role::findByPK($role->id)?->delete();
            }
        }
    }

    /** @param list<string> $permissions */
    private function role(int $priority, array $permissions): Role
    {
        $role = new Role();
        $role->name = 'phpunit_retain_' . bin2hex(random_bytes(4));
        $role->priority = $priority;
        $role->save();
        foreach ($permissions as $name) {
            $role->addPermission(Permission::findOne(['name' => $name]) ?? $this->permission($name));
        }
        $role->saveOrFail();

        return $role;
    }

    private function permission(string $name): Permission
    {
        $permission = new Permission();
        $permission->name = $name;
        $permission->desc = $name;
        $permission->saveOrFail();

        return $permission;
    }

    /** @param list<Role> $roles */
    private function user(array $roles): User
    {
        $user = new User();
        $user->name = 'PHPUnit Retain';
        $user->email = 'phpunit_retain_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        foreach ($roles as $role) {
            $user->addRole($role);
        }
        $user->saveOrFail();

        return $user;
    }
}
