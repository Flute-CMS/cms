<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\UI\Support\SelectOptionsBuilder;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A preselected value renders only when the alias scope lets the staff member see that row.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SelectPreloadScopeTest extends IntegrationTestCase
{
    public function test_every_user_picker_lists_the_staff_member_and_higher_ranks_but_the_role_one_does_not(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $users = [];
        $roles = [];

        try {
            $roles[] = $staffRole = $this->makeRole(10, ['admin', 'admin.users']);
            $roles[] = $highRole = $this->makeRole(50, []);
            $users[] = $staff = $this->makeUser('staff', [$staffRole]);
            $users[] = $high = $this->makeUser('high', [$highRole]);
            $users[] = $plain = $this->makeUser('plain', []);

            user()->clearCurrentUser();
            user()->setCurrentUser($staff);

            $options = ( new SelectOptionsBuilder([
                'entity' => 'users',
                'valueField' => 'id',
                'displayField' => 'name',
            ]) )->preloadSelectedOptions([$high->id, $plain->id, $staff->id]);
            self::assertIsArray($options);
            self::assertSame(
                [$high->id, $plain->id, $staff->id],
                array_values(array_intersect([$high->id, $plain->id, $staff->id], array_keys($options))),
            );

            $manageable = new SelectOptionsBuilder([
                'entity' => 'users-manageable',
                'valueField' => 'id',
                'displayField' => 'name',
            ]);
            $options = $manageable->preloadSelectedOptions([$high->id, $plain->id, $staff->id]);
            self::assertIsArray($options);
            self::assertSame([$plain->id], array_keys($options));
            self::assertSame([], $manageable->preloadSelectedOptions([$high]));

            $conditioned = new SelectOptionsBuilder([
                'entity' => 'users',
                'valueField' => 'id',
                'displayField' => 'name',
                'conditions' => ['id' => $staff->id],
            ]);
            self::assertSame([], $conditioned->preloadSelectedOptions([$plain->id]));
        } finally {
            user()->clearCurrentUser();
            foreach ($users as $user) {
                User::query()->where('id', $user->id)->fetchOne()?->delete();
            }
            foreach ($roles as $role) {
                Role::query()->where('id', $role->id)->fetchOne()?->delete();
            }
        }
    }

    /** @param list<string> $permissions */
    private function makeRole(int $priority, array $permissions): Role
    {
        $role = new Role();
        $role->name = 'phpunit_select_' . $priority . '_' . bin2hex(random_bytes(3));
        $role->priority = $priority;
        $role->save();
        foreach ($permissions as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            if (!$permission instanceof Permission) {
                $permission = new Permission();
                $permission->name = $name;
                $permission->desc = $name;
                $permission->save();
            }
            $role->addPermission($permission);
        }
        $role->save();

        return $role;
    }

    /** @param list<Role> $roles */
    private function makeUser(string $suffix, array $roles): User
    {
        $user = new User();
        $user->name = 'PHPUnit Select ' . $suffix;
        $user->email = 'phpunit_select_' . $suffix . '_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        foreach ($roles as $role) {
            $user->addRole($role);
        }
        $user->save();

        return $user;
    }
}
