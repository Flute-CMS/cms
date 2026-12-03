<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\User;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\Policies\UserPolicy;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\FakePermissionService;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

require_once __DIR__ . '/../../../../../app/Core/Services/UserService.php';
require_once __DIR__ . '/../../../Core/Authorization/Fixtures/FakePermissionService.php';

/**
 * Record-level gate for user delete and edit, wired as in production: AdminAuthorization -> UserService::canOn -> PolicyRegistry -> UserPolicy.
 */
final class UserListScreenRecordAuthzTest extends FluteTestCase
{
    public function test_lower_priority_admin_is_blocked_at_record_level_for_delete(): void
    {
        $actor = $this->user(1, 3); // priority 3
        $target = $this->user(2, 5); // higher priority — must be untouchable
        $gate = $this->gateFor($actor);

        // The gate call that precedes User::delete(); a lower-priority actor must get 403.
        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord($target, 'users.delete', 'admin.users');
    }

    public function test_lower_priority_admin_blocked_non_throwing_in_bulk_loop(): void
    {
        $actor = $this->user(1, 3);
        $target = $this->user(2, 5);

        // Bulk loops use the non-throwing variant to skip denied records.
        self::assertFalse($this->gateFor($actor)->allowsRecord($target, 'users.delete', 'admin.users'));
    }

    public function test_higher_priority_admin_still_permitted_to_delete(): void
    {
        $actor = $this->user(1, 5);
        $target = $this->user(2, 3);
        $gate = $this->gateFor($actor);

        $gate->authorizeRecord($target, 'users.delete', 'admin.users');

        self::assertTrue($gate->allowsRecord($target, 'users.delete', 'admin.users'));
    }

    public function test_admin_blocked_at_record_level_for_edit_mutations(): void
    {
        $actor = $this->user(1, 3);
        $target = $this->user(2, 5);

        // Edit mutations are gated by users.edit.
        self::assertFalse($this->gateFor($actor)->allowsRecord($target, 'users.edit', 'admin.users'));
    }

    public function test_boss_admin_can_delete_any_user(): void
    {
        $actor = $this->user(1, 1, ['admin.boss']);
        $target = $this->user(2, 99);

        $this->gateFor($actor)->authorizeRecord($target, 'users.delete', 'admin.users');

        self::assertTrue(true);
    }

    /**
     * Builds the production gate wiring around a single fake user service that
     * acts as both the gate's user delegate and the policy's collaborator.
     */
    private function gateFor(User $actor): AdminAuthorization
    {
        // The policy's collaborator is a user service bound to the same registry
        // (getCurrentUser()/canEditUser() drive the peer-priority decision).
        $policyUsers = new FakePermissionService($actor);
        $policy = new UserPolicy($policyUsers);

        // The registry must hand back the collaborator-wired policy instance, so
        // give it a tiny container that returns our prebuilt UserPolicy.
        $registry = new PolicyRegistry($this->container([UserPolicy::class => $policy]));
        $registry->register(User::class, UserPolicy::class);

        // The gate's user delegate dispatches canOn() through this same registry
        // (the fake overrides policyRegistry() to use the injected one).
        $users = new FakePermissionService($actor, $registry);

        return new AdminAuthorization($users, $registry);
    }

    /**
     * @param array<class-string, object> $entries
     */
    private function container(array $entries): ContainerInterface
    {
        return new class($entries) implements ContainerInterface {
            /** @param array<class-string, object> $entries */
            public function __construct(
                private array $entries,
            ) {
            }

            public function get(string $id): mixed
            {
                return $this->entries[$id] ?? throw new \RuntimeException("No entry: {$id}");
            }

            public function has(string $id): bool
            {
                return isset($this->entries[$id]);
            }
        };
    }

    private function user(int $id, int $priority, array $permissions = []): User
    {
        $role = new Role();
        $role->priority = $priority;
        $role->permissions = array_map(static function (string $name): Permission {
            static $permId = 1;

            $permission = new Permission();
            $permission->id = $permId++;
            $permission->name = $name;

            return $permission;
        }, $permissions);

        $user = new User();
        $user->id = $id;
        $user->roles = [$role];

        return $user;
    }
}
