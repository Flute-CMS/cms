<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Roles\Handlers\AddRoleMembersAction;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Admin\Packages\User\Handlers\AddUserRoleAction;
use Flute\Admin\Packages\User\Handlers\RevokeUserRoleAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserRole;
use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Services\GrantService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Throwable;

/**
 * A role change made under the rank lock is announced once it is committed and the lock is free, and only then.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RoleChangeAnnouncedTest extends IntegrationTestCase
{
    private string $prefix;

    private Role $target;

    protected static function ownedTables(): array
    {
        return ['roles'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);
        $this->prefix = 'phpunit_role_announced_' . bin2hex(random_bytes(3)) . '_';
        $own = $this->role('own', 10, ['admin.roles', 'admin.users']);
        $this->target = $this->role('target', 5);
        user()->setCurrentUser($this->user('actor', $own), announce: false);
    }

    protected function tearDown(): void
    {
        user()->clearCurrentUser();
        db()->delete('users', ['name' => ['LIKE' => $this->prefix . '%']])->run();
        db()->delete('roles', ['name' => ['LIKE' => $this->prefix . '%']])->run();
        parent::tearDown();
    }

    public function test_a_listener_runs_once_the_role_row_is_committed_and_the_lock_is_free(): void
    {
        $member = $this->user('member');
        $seen = [];
        events()->addListener(UserRolesChangedEvent::NAME, function (UserRolesChangedEvent $event) use (&$seen): void {
            $seen[] = $this->secondConnection($event->user->id, $event->added[0]);
        });

        $answer = ( new AddUserRoleAction() )(PageContext::permissive([
            'id' => $member->id,
            'role' => $this->target->id,
        ]));

        self::assertTrue($answer->isOk());
        self::assertSame(['stored free'], $seen);
    }

    public function test_an_account_created_with_a_role_in_this_process_takes_another(): void
    {
        $member = $this->user('member', $this->role('held', 1));

        $answer = ( new AddUserRoleAction() )(PageContext::permissive([
            'id' => $member->id,
            'role' => $this->target->id,
        ]));

        self::assertTrue($answer->isOk());
        $names = array_map(static fn(UserRole $row): string => $row->role->name, UserRole::ofUser($member->id));
        sort($names);
        self::assertSame([$this->prefix . 'held', $this->prefix . 'target'], $names);
    }

    public function test_a_write_that_fails_announces_nothing(): void
    {
        $member = $this->user('member');
        $announced = $this->announced();

        try {
            RoleRanks::write([$this->target, $member], static fn(): bool => true, function () use ($member): never {
                app(GrantService::class)->grantRole($member, $this->target);

                throw new RuntimeException('a later step of the write');
            });
            self::fail('the write threw');
        } catch (RuntimeException) {
            self::assertSame([], $announced->getArrayCopy());
            self::assertSame([], $this->holders());
        }
    }

    public function test_a_second_write_on_the_account_passes_after_the_first_changed_its_roles(): void
    {
        $member = $this->user('member');
        $perk = $this->role('perk', 4, ['admin.users']);
        $changes = [];
        events()->addListener(UserRolesChangedEvent::NAME, static function (UserRolesChangedEvent $event) use (
            &$changes,
        ): void {
            $changes[] = [$event->added, $event->removed];
        });

        $given = ( new AddUserRoleAction() )(PageContext::permissive(['id' => $member->id, 'role' => $perk->id]));
        $taken = ( new RevokeUserRoleAction() )(PageContext::permissive([
            'id' => $member->id,
            'roleId' => $perk->id,
        ]));

        self::assertTrue($given->isOk());
        self::assertTrue($taken->isOk());
        self::assertSame([[[$perk->id], []], [[], [$perk->id]]], $changes);
        self::assertSame([], db()->select('id')->from('user_roles')->where('user_id', $member->id)->fetchAll());
    }

    public function test_a_bulk_assignment_that_fails_midway_announced_exactly_what_it_stored(): void
    {
        $members = [];
        foreach (['one', 'two', 'three', 'four', 'five'] as $name) {
            $members[] = $this->user($name);
        }
        // The third account cannot be saved, so its grant throws: its login is another account's.
        $members[2]->login = $members[0]->login;
        $announced = $this->announced(failing: true);

        try {
            ( new AddRoleMembersAction() )(PageContext::permissive([
                'id' => $this->target->id,
                'users' => array_map(static fn(User $member): int => $member->id, $members),
            ]));
            self::fail('the third grant threw');
        } catch (Throwable $e) {
            self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        }

        self::assertSame([$members[0]->id, $members[1]->id], $this->holders());
        self::assertSame($this->holders(), $announced->getArrayCopy());
    }

    /**
     * The ids of the accounts announced as given the target role, in order. A failing listener throws after noting it.
     *
     * @return \ArrayObject<int, int>
     */
    private function announced(bool $failing = false): \ArrayObject
    {
        /** @var \ArrayObject<int, int> $announced */
        $announced = new \ArrayObject();
        events()->addListener(UserRolesChangedEvent::NAME, function (UserRolesChangedEvent $event) use (
            $announced,
            $failing,
        ): void {
            if (in_array($this->target->id, $event->added, true)) {
                $announced->append($event->user->id);
            }
            if ($failing) {
                throw new RuntimeException('a listener that fails');
            }
        });

        return $announced;
    }

    /** @return list<int> the accounts holding the target role, as stored */
    private function holders(): array
    {
        return array_map('intval', array_column(
            db()
                ->select('user_id')
                ->from('user_roles')
                ->where('role_id', $this->target->id)
                ->orderBy('user_id')
                ->fetchAll(),
            'user_id',
        ));
    }

    private function secondConnection(int $userId, int $roleId): string
    {
        $worker = proc_open(
            [PHP_BINARY, __DIR__ . '/../Fixtures/role-row-visible-worker.php', (string) $userId, (string) $roleId],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $out = trim((string) stream_get_contents($pipes[1]));
        proc_close($worker);

        return $out;
    }

    /** @param list<string> $permissions */
    private function role(string $name, int $rank, array $permissions = []): Role
    {
        $role = new Role();
        $role->name = $this->prefix . $name;
        $role->priority = $rank;
        foreach ($permissions as $permission) {
            $role->addPermission(Permission::findOne(['name' => $permission]));
        }
        $role->saveOrFail();

        return $role;
    }

    private function user(string $name, ?Role $role = null): User
    {
        $user = new User();
        $user->name = $this->prefix . $name;
        $user->login = $this->prefix . $name;
        $user->email = $this->prefix . $name . '@example.test';
        if ($role !== null) {
            $user->addRole($role);
        }
        $user->saveOrFail();

        return $user;
    }
}
