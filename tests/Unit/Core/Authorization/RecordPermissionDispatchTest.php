<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\DispatchStubPolicy;
use Flute\Tests\Unit\Core\Authorization\Fixtures\DispatchStubRecord;
use Flute\Tests\Unit\Core\Authorization\Fixtures\FakePermissionService;

require_once __DIR__ . '/../../../../app/Core/Services/UserService.php';

final class RecordPermissionDispatchTest extends FluteTestCase
{
    public function test_policy_decides_when_registered_for_record_class(): void
    {
        $service = new FakePermissionService($this->user(1, 5, ['records.edit']), $this->registryWithStubPolicy());

        $allowedRecord = new DispatchStubRecord();
        $allowedRecord->allowed = true;

        self::assertTrue($service->can('records.edit', $allowedRecord));
        self::assertTrue($service->canOn('records.edit', $allowedRecord));
    }

    public function test_policy_denial_wins_even_when_actor_has_string_permission(): void
    {
        $service = new FakePermissionService($this->user(1, 5, ['records.edit']), $this->registryWithStubPolicy());

        $deniedRecord = new DispatchStubRecord();

        self::assertFalse($service->can('records.edit', $deniedRecord));
        self::assertTrue($service->can('records.edit'), 'plain string check must stay untouched');
    }

    public function test_no_policy_denies_even_with_string_permission(): void
    {
        $granted = new FakePermissionService($this->user(1, 5, ['records.edit']), new PolicyRegistry());
        $denied = new FakePermissionService($this->user(2, 5), new PolicyRegistry());

        $record = new DispatchStubRecord();

        self::assertFalse(
            $granted->can('records.edit', $record),
            'entity without policy must be denied (default deny, docs/11 §12.2)',
        );
        self::assertFalse($denied->can('records.edit', $record));
        self::assertTrue($granted->can('records.edit'), 'plain string check must stay untouched');
    }

    public function test_missing_registry_denies_record_check(): void
    {
        $service = new FakePermissionService($this->user(1, 5, ['records.edit']));

        self::assertFalse(
            $service->can('records.edit', new DispatchStubRecord()),
            'unresolvable registry must deny, not fall back',
        );
        self::assertTrue($service->can('records.edit'), 'plain string check must stay untouched');
    }

    public function test_registered_policy_without_ability_method_denies(): void
    {
        $service = new FakePermissionService($this->user(1, 5, ['records.publish']), $this->registryWithStubPolicy());

        self::assertFalse($service->can('records.publish', new DispatchStubRecord()));
    }

    public function test_record_check_requires_logged_in_user(): void
    {
        $service = new FakePermissionService(null, $this->registryWithStubPolicy());

        $allowedRecord = new DispatchStubRecord();
        $allowedRecord->allowed = true;

        self::assertFalse($service->can('records.edit', $allowedRecord));
    }

    public function test_callback_argument_keeps_working(): void
    {
        $service = new FakePermissionService($this->user(1, 5, ['records.edit']));
        $called = false;

        self::assertTrue($service->can('records.edit', static function () use (&$called): void {
            $called = true;
        }));
        self::assertTrue($called);
    }

    public function test_target_priority_is_memoized_per_request_by_user_id(): void
    {
        $service = new FakePermissionService($this->user(1, 5));

        $target = $this->user(2, 3);

        self::assertSame(3, $service->getHighestPriority($target));

        $boostedRole = new Role();
        $boostedRole->priority = 10;
        $target->roles = [$boostedRole];

        self::assertSame(3, $service->getHighestPriority($target), 'second lookup must hit the per-request cache');

        $sameUserOtherInstance = $this->user(2, 10);

        self::assertSame(3, $service->getHighestPriority($sameUserOtherInstance), 'cache key is the user id');
    }

    public function test_invalidate_priority_cache_drops_memoized_value(): void
    {
        $service = new FakePermissionService($this->user(1, 5));

        $target = $this->user(2, 3);

        self::assertSame(3, $service->getHighestPriority($target));

        $boostedRole = new Role();
        $boostedRole->priority = 10;
        $target->roles = [$boostedRole];

        $service->invalidatePriorityCache($target);

        self::assertSame(10, $service->getHighestPriority($target));
    }

    public function test_current_user_priority_memoization_is_untouched(): void
    {
        $currentUser = $this->user(1, 5);
        $service = new FakePermissionService($currentUser);

        self::assertSame(5, $service->getHighestPriority());
        self::assertSame(5, $service->getHighestPriority($currentUser));
    }

    private function registryWithStubPolicy(): PolicyRegistry
    {
        $registry = new PolicyRegistry();
        $registry->register(DispatchStubRecord::class, DispatchStubPolicy::class);

        return $registry;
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
