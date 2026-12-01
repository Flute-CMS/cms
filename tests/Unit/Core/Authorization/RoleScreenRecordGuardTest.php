<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\Policies\RolePolicy;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\FakePermissionService;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

require_once __DIR__ . '/../../../../app/Core/Services/UserService.php';

/**
 * Record-level guard on the Roles screen mutations, through the same gate and policy stack.
 */
final class RoleScreenRecordGuardTest extends FluteTestCase
{
    public function test_delete_role_is_blocked_for_lower_priority_actor(): void
    {
        $actor = $this->user(1, 5);
        $gate = $this->gateFor($actor);

        // Role priority 6 sits above the actor's highest (5).
        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord($this->role(6), 'roles.delete', 'admin.roles');
    }

    public function test_delete_role_succeeds_for_permitted_actor(): void
    {
        $actor = $this->user(1, 5);
        $gate = $this->gateFor($actor);

        $gate->authorizeRecord($this->role(4), 'roles.delete', 'admin.roles');

        self::assertTrue($gate->allowsRecord($this->role(4), 'roles.delete', 'admin.roles'));
        self::assertFalse($gate->allowsRecord($this->role(5), 'roles.delete', 'admin.roles'));
    }

    public function test_update_role_is_blocked_for_lower_priority_actor(): void
    {
        $actor = $this->user(1, 2);
        $gate = $this->gateFor($actor);

        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord($this->role(3), 'roles.update', 'admin.roles');
    }

    public function test_reorder_role_is_skipped_for_lower_priority_actor(): void
    {
        // Reorder skips denied roles instead of throwing.
        $actor = $this->user(1, 2);
        $gate = $this->gateFor($actor);

        self::assertFalse($gate->allowsRecord($this->role(9), 'roles.reorder', 'admin.roles'));
        self::assertTrue($gate->allowsRecord($this->role(1), 'roles.reorder', 'admin.roles'));
    }

    public function test_create_role_priority_zero_is_permitted_for_normal_actor(): void
    {
        // saveRole forces priority 0, so any logged-in admin may create.
        $actor = $this->user(1, 1);
        $gate = $this->gateFor($actor);

        $gate->authorizeRecord($this->role(0), 'roles.create', 'admin.roles');

        self::assertTrue(true);
    }

    public function test_boss_actor_can_delete_any_role(): void
    {
        $actor = $this->user(1, 1, ['admin.boss']);
        $gate = $this->gateFor($actor);

        $gate->authorizeRecord($this->role(99), 'roles.delete', 'admin.roles');

        self::assertTrue($gate->allowsRecord($this->role(99), 'roles.update', 'admin.roles'));
    }

    /**
     * Real gate: AdminAuthorization -> FakePermissionService -> RolePolicy.
     */
    private function gateFor(User $actor): AdminAuthorization
    {
        // Set after the service is built, so the policy shares the instance the gate dispatches through.
        $container = new class implements ContainerInterface {
            public ?object $users = null;

            public function get(string $id): mixed
            {
                return new RolePolicy($this->users);
            }

            public function has(string $id): bool
            {
                return $id === RolePolicy::class;
            }
        };

        $registry = new PolicyRegistry($container);
        $registry->register(Role::class, RolePolicy::class);

        // The service resolves policies through its own registry, so the fake needs it too.
        $users = new FakePermissionService($actor, $registry);
        $container->users = $users;

        return new AdminAuthorization($users, $registry);
    }

    private function role(int $priority): Role
    {
        $role = new Role();
        $role->id = 100 + $priority;
        $role->priority = $priority;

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
