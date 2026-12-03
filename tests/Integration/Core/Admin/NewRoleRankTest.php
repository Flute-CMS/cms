<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Roles\Handlers\CreateRoleAction;
use Flute\Admin\Packages\Roles\Handlers\ReorderRolesAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Resources\Entity\RoleResource;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Rank is strict: a role created at the default role's rank would let its holders manage no ordinary player,
 * and one created on a taken rank would tie with, and so lose power over, the role already there.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NewRoleRankTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $roles = [];

    private ?User $user = null;

    protected static function ownedTables(): array
    {
        return ['roles'];
    }

    public function test_a_new_role_starts_above_the_default_role_and_below_its_creator(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        // The site's own roles sit far above the ones the test ranks, and get their ranks back after it.
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);

        try {
            $default = $this->role(7);
            config()->set('auth.default_role', $default->id);

            $boss = $this->role(20, 'admin.boss');
            $this->signIn($boss);
            self::assertSame(8, $this->createRole()->priority);
            self::assertSame(21, $this->rank($boss));

            $creator = $this->role(30, 'admin.roles');
            $this->signIn($creator);
            $created = $this->createRole();
            self::assertSame(8, $created->priority, 'right above the default role, the earlier new one moves up');
            self::assertSame(31, $this->rank($creator), 'and stays below its creator');

            config()->set('auth.default_role', null);
            $this->signIn($boss);
            self::assertSame(1, $this->createRole()->priority, 'above players who hold no role');
            self::assertSame(8, $this->rank($default), 'every role from that rank up moved one higher');
            $this->assertRanksDistinct();
        } finally {
            $this->forget();
        }
    }

    public function test_a_fresh_install_gets_a_role_between_its_two_roles(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);

        try {
            $player = $this->role(1);
            $admin = $this->role(2, 'admin.boss');
            config()->set('auth.default_role', $player->id);
            $this->signIn($admin);

            self::assertSame(2, $this->createRole()->priority, 'never the admin role\'s own rank');
            self::assertSame(3, $this->rank($admin));
            self::assertSame(1, $this->rank($player));

            $viaApi = Role::make([]);
            ( new RoleResource() )->hydrate($viaApi, ['name' => 'phpunit_rank_api']);
            $viaApi->saveOrFail();
            $this->roles[] = $viaApi->id;
            self::assertSame(2, $this->rank($viaApi), 'a role made over the API is placed the same way');
            self::assertSame(4, $this->rank($admin));
            $this->assertRanksDistinct();
        } finally {
            $this->forget();
        }
    }

    public function test_a_role_on_the_next_rank_moves_up_instead_of_sharing_it(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);

        try {
            $player = $this->role(1);
            $moderator = $this->role(2);
            $owner = $this->role(20, 'admin.boss');
            config()->set('auth.default_role', $player->id);
            $this->signIn($owner);

            self::assertSame(2, $this->createRole()->priority);
            self::assertSame(3, $this->rank($moderator), 'a moderator keeps outranking the new role');
            self::assertSame(21, $this->rank($owner));
            $this->assertRanksDistinct();
        } finally {
            $this->forget();
        }
    }

    public function test_a_role_placed_without_a_signed_in_account_is_not_capped_and_a_null_rank_counts_as_none(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);

        try {
            $player = $this->role(1);
            $admin = $this->role(2, 'admin.boss');
            config()->set('auth.default_role', $player->id);
            user()->clearCurrentUser();

            $viaKey = Role::make([]);
            ( new RoleResource() )->hydrate($viaKey, ['name' => 'phpunit_rank_key']);
            $viaKey->saveOrFail();
            $this->roles[] = $viaKey->id;
            self::assertSame(2, $this->rank($viaKey), 'a key has no rank of its own to cap the role at');

            $nulled = Role::make([]);
            ( new RoleResource() )->hydrate($nulled, ['name' => 'phpunit_rank_null', 'priority' => null]);
            $nulled->saveOrFail();
            $this->roles[] = $nulled->id;
            self::assertSame(2, $this->rank($nulled), 'a null rank is placed, not put at 0');
            self::assertSame(1, $this->rank($player));
            self::assertSame(4, $this->rank($admin));
            $this->assertRanksDistinct();
        } finally {
            $this->forget();
        }
    }

    public function test_a_reorder_deals_the_ranks_the_table_holds_not_a_copy_read_earlier(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);

        try {
            $boss = $this->role(50, 'admin.boss');
            $this->signIn($boss);
            $low = $this->role(3);
            $high = $this->role(5);
            // A role created meanwhile moved it: the loaded copy still says 5.
            db()->update('roles', ['priority' => 6], ['id' => $high->id])->run();

            $result = ( new ReorderRolesAction() )(
                new PageContext(['order' => [$low->id, $high->id]], [], static fn(): bool => true),
            );

            self::assertTrue($result->isOk());
            self::assertSame(6, $this->rank($low));
            self::assertSame(3, $this->rank($high));
        } finally {
            $this->forget();
        }
    }

    private function rank(Role $role): int
    {
        return (int) db()->select('priority')->from('roles')->where('id', $role->id)->run()->fetchColumn();
    }

    private function assertRanksDistinct(): void
    {
        $ranks = array_map(
            static fn(array $row): int => (int) $row['priority'],
            $this->ownRows('roles', 'priority')->fetchAll(),
        );
        self::assertCount(count($ranks), array_unique($ranks), implode(', ', $ranks));
    }

    private function forget(): void
    {
        user()->clearCurrentUser();
        if ($this->user !== null) {
            db()->delete('users', ['id' => $this->user->id])->run();
        }
        foreach ($this->roles as $id) {
            db()->delete('role_permissions', ['role_id' => $id])->run();
            db()->delete('user_roles', ['role_id' => $id])->run();
            db()->delete('roles', ['id' => $id])->run();
        }
    }

    private function createRole(): Role
    {
        ( new CreateRoleAction() )(
            new PageContext(['name' => 'phpunit_new_' . bin2hex(random_bytes(3))], [], static fn(): bool => true),
        );
        $role = Role::query()->orderBy('id', 'DESC')->fetchOne();
        self::assertInstanceOf(Role::class, $role);
        $this->roles[] = $role->id;

        return $role;
    }

    private function role(int $priority, ?string $permission = null): Role
    {
        $role = new Role();
        $role->name = 'phpunit_rank_' . bin2hex(random_bytes(3));
        $role->priority = $priority;
        $role->save();
        $this->roles[] = $role->id;
        if ($permission !== null) {
            $existing = Permission::query()->where(['name' => $permission])->fetchOne();
            self::assertInstanceOf(Permission::class, $existing);
            $role->addPermission($existing);
            $role->save();
        }

        return $role;
    }

    private function signIn(Role $role): void
    {
        if ($this->user !== null) {
            db()->delete('users', ['id' => $this->user->id])->run();
        }
        $user = new User();
        $user->name = 'PHPUnit Rank';
        $user->email = 'phpunit_rank_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->addRole($role);
        $user->save();
        $this->user = $user;

        user()->clearCurrentUser();
        user()->setCurrentUser($user);
    }
}
