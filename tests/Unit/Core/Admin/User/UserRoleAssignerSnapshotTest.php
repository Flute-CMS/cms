<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\User;

use Flute\Admin\Packages\User\Support\UserRoleAssigner;
use Flute\Tests\Support\FluteTestCase;

final class UserRoleAssignerSnapshotTest extends FluteTestCase
{
    public function test_roleSnapshot_keys_by_id_and_stores_name(): void
    {
        $assigner = new UserRoleAssigner();

        $snapshot = $assigner->roleSnapshot([
            $this->role(5, 'Admin'),
            $this->role(7, 'Moderator'),
        ]);

        self::assertSame(['id:5' => 'Admin', 'id:7' => 'Moderator'], $snapshot);
    }

    public function test_roleSnapshot_falls_back_to_name_key_when_id_missing(): void
    {
        $assigner = new UserRoleAssigner();

        $snapshot = $assigner->roleSnapshot([
            $this->role(null, 'Pending'),
        ]);

        self::assertSame(['name:Pending' => 'Pending'], $snapshot);
    }

    public function test_roleSnapshot_empty_iterable_returns_empty_array(): void
    {
        $assigner = new UserRoleAssigner();

        self::assertSame([], $assigner->roleSnapshot([]));
    }

    public function test_priorityFromRoles_returns_highest_priority(): void
    {
        $assigner = new UserRoleAssigner();

        $highest = $assigner->priorityFromRoles([
            $this->role(1, 'A', 10),
            $this->role(2, 'B', 40),
            $this->role(3, 'C', 25),
        ]);

        self::assertSame(40, $highest);
    }

    public function test_priorityFromRoles_empty_iterable_returns_zero(): void
    {
        $assigner = new UserRoleAssigner();

        self::assertSame(0, $assigner->priorityFromRoles([]));
    }

    private function role(?int $id, string $name, int $priority = 0): object
    {
        $role = new \stdClass();
        if ($id !== null) {
            $role->id = $id;
        }
        $role->name = $name;
        $role->priority = $priority;

        return $role;
    }
}
