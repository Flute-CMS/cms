<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Roles\Handlers\DeleteRoleAction;
use Flute\Admin\Packages\Roles\Handlers\UpdateRoleAction;
use Flute\Admin\Packages\User\Handlers\AddUserRoleAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Http\Controllers\ResourceApiController;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A write that waits for the rank lock is judged on what the writer before it left: an admin demoted meanwhile, or a
 * role or account lifted above them, writes nothing.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RankLockedWriteRaceTest extends IntegrationTestCase
{
    private string $prefix;

    private Role $own;

    private Role $spare;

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
        $this->prefix = 'phpunit_rank_locked_' . bin2hex(random_bytes(3)) . '_';
        $this->own = $this->role('own', 10, ['admin.roles', 'admin.users']);
        $this->spare = $this->role('spare', 1);
        $this->target = $this->role('target', 5);
        $actor = $this->user('actor', $this->own);
        user()->setCurrentUser($actor, announce: false);
        self::assertSame(10, user()->getHighestPriority());
    }

    protected function tearDown(): void
    {
        user()->clearCurrentUser();
        db()->delete('users', ['name' => ['LIKE' => $this->prefix . '%']])->run();
        db()->delete('roles', ['name' => ['LIKE' => $this->prefix . '%']])->run();
        parent::tearDown();
    }

    public function test_an_edit_waiting_for_the_lock_is_refused_after_the_demotion(): void
    {
        $refused = $this->whileDemoted(fn() => ( new UpdateRoleAction() )(PageContext::permissive([
            'id' => $this->target->id,
            'name' => $this->prefix . 'renamed',
        ])));

        self::assertInstanceOf(AccessDeniedHttpException::class, $refused);
        self::assertSame(['target'], $this->roleNames());
    }

    public function test_a_delete_waiting_for_the_lock_is_refused_after_the_demotion(): void
    {
        $refused = $this->whileDemoted(fn() => ( new DeleteRoleAction() )(PageContext::permissive([
            'id' => $this->target->id,
        ])));

        self::assertInstanceOf(AccessDeniedHttpException::class, $refused);
        self::assertContains('target', $this->roleNames());
    }

    public function test_an_assignment_waiting_for_the_lock_is_refused_after_the_demotion(): void
    {
        $member = $this->user('member', $this->spare);

        $answer = $this->whileDemoted(fn() => ( new AddUserRoleAction() )(PageContext::permissive([
            'id' => $member->id,
            'role' => $this->target->id,
        ])));

        self::assertFalse($answer->isOk());
        self::assertSame([], $this->assignments($member));
    }

    public function test_an_edit_waiting_for_the_lock_is_refused_after_the_role_was_raised_above_the_actor(): void
    {
        $refused = $this->whileMoved(
            $this->target,
            20,
            $this->spare,
            2,
            fn() => ( new UpdateRoleAction() )(PageContext::permissive([
                'id' => $this->target->id,
                'name' => $this->prefix . 'renamed',
            ])),
        );

        self::assertInstanceOf(AccessDeniedHttpException::class, $refused);
        self::assertSame(['target'], $this->roleNames());
    }

    public function test_an_assignment_waiting_for_the_lock_is_refused_after_the_account_was_raised_above_the_actor(): void
    {
        $member = $this->user('member', $this->spare);

        $answer = $this->whileMoved(
            $this->spare,
            20,
            $this->target,
            6,
            fn() => ( new AddUserRoleAction() )(PageContext::permissive([
                'id' => $member->id,
                'role' => $this->target->id,
            ])),
        );

        self::assertFalse($answer->isOk());
        self::assertSame([], $this->assignments($member));
    }

    public function test_an_assignment_waiting_for_the_lock_is_refused_after_the_role_got_a_permission_the_actor_lacks(): void
    {
        $member = $this->user('member', $this->spare);

        $answer = $this->whileMoved(
            $this->target,
            6,
            $this->spare,
            2,
            fn() => ( new AddUserRoleAction() )(PageContext::permissive([
                'id' => $member->id,
                'role' => $this->target->id,
            ])),
            'admin.boss',
        );

        self::assertFalse($answer->isOk());
        self::assertSame([], $this->assignments($member));
    }

    public function test_an_assignment_that_waited_and_is_still_allowed_is_stored_and_announced_once(): void
    {
        $member = $this->user('member');
        db()->insert('user_roles')->values(['user_id' => $member->id, 'role_id' => $this->spare->id])->run();
        $announced = 0;
        events()->addListener(UserRolesChangedEvent::NAME, function (UserRolesChangedEvent $event) use (
            &$announced,
        ): void {
            $announced += (int) ( $event->added === [$this->target->id] );
        });

        $answer = $this->whileMoved(
            $this->spare,
            2,
            $this->target,
            6,
            fn() => ( new AddUserRoleAction() )(PageContext::permissive([
                'id' => $member->id,
                'role' => $this->target->id,
            ])),
        );

        self::assertTrue($answer->isOk());
        self::assertCount(1, $this->assignments($member));
        self::assertSame(1, $announced);
    }

    public function test_a_key_patch_waiting_for_the_lock_is_refused_after_its_owner_was_demoted(): void
    {
        $request = FluteRequest::create(
            '/api/v1/roles/' . $this->target->id,
            'PATCH',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: (string) json_encode(['color' => '#123456']),
        );
        $request->attributes->set(
            ApiActor::REQUEST_ATTRIBUTE,
            new ApiActor(1, ['admin.roles'], 'PHPUnit', ['roles:write'], user()->getCurrentUser()?->id),
        );
        user()->clearCurrentUser();

        $answer = $this->whileDemoted(fn() => ( new ResourceApiController() )->update(
            $request,
            'roles',
            (string) $this->target->id,
        ));

        self::assertSame('forbidden', json_decode((string) $answer->getContent(), true)['errors'][0]['code'] ?? null);
        self::assertNotSame(
            '#123456',
            db()->select('color')->from('roles')->where('id', $this->target->id)->run()->fetchColumn(),
        );
    }

    /** The actor's role moved 10 → 1 while $write waits: {@see self::whileMoved()}. */
    private function whileDemoted(callable $write): mixed
    {
        return $this->whileMoved($this->own, 1, $this->spare, 10, $write);
    }

    /**
     * Runs $write while another process holds the rank lock (the marker file appears with the lock), moves the two
     * roles to the given ranks and, when a permission is named, gives it to the first; asserts that $write waited
     * for that commit. Returns what $write returned or threw.
     */
    private function whileMoved(
        Role $role,
        int $rank,
        Role $other,
        int $otherRank,
        callable $write,
        ?string $permission = null,
    ): mixed {
        $marker = sys_get_temp_dir() . '/flute-rank-boss-' . bin2hex(random_bytes(4));
        $boss = proc_open(
            [
                PHP_BINARY,
                __DIR__ . '/../Fixtures/role-demote-worker.php',
                $marker,
                (string) $role->id,
                (string) $rank,
                (string) $other->id,
                (string) $otherRank,
                '800',
                ...( $permission === null ? [] : [$permission] ),
            ],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        $deadline = microtime(true) + 20.0;
        while (!is_file($marker) && microtime(true) < $deadline) {
            usleep(100_000);
        }
        if (!is_file($marker)) {
            $out = trim((string) stream_get_contents($pipes[1]));
            $err = trim((string) stream_get_contents($pipes[2]));
            proc_close($boss);
            self::fail('the boss never took the rank lock: ' . $out . ' ' . $err);
        }

        try {
            $result = $write();
        } catch (AccessDeniedHttpException $e) {
            $result = $e;
        } finally {
            @unlink($marker);
        }
        $returned = microtime(true);

        $out = trim((string) stream_get_contents($pipes[1]));
        $err = trim((string) stream_get_contents($pipes[2]));
        proc_close($boss);
        self::assertMatchesRegularExpression('/^[\d.]+ [\d.]+$/', $out, $out . ' ' . $err);
        [, $bossReleased] = array_map('floatval', explode(' ', $out));
        self::assertGreaterThan($bossReleased, $returned, 'the write waited for the boss to commit');

        return $result;
    }

    /** @return list<array{id: int}> the member's rows of the target role */
    private function assignments(User $member): array
    {
        return db()
            ->select('id')
            ->from('user_roles')
            ->where([
                'user_id' => $member->id,
                'role_id' => $this->target->id,
            ])
            ->fetchAll();
    }

    /** @return list<string> the test's roles left that start with the target, without the prefix */
    private function roleNames(): array
    {
        $names = array_column(
            db()
                ->select('name')
                ->from('roles')
                ->where('name', 'LIKE', $this->prefix . 't%')
                ->fetchAll(),
            'name',
        );

        return array_values(array_map(fn(string $name): string => substr($name, strlen($this->prefix)), $names));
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
        $user->email = $this->prefix . $name . '@example.test';
        if ($role !== null) {
            $user->addRole($role);
        }
        $user->saveOrFail();

        return $user;
    }
}
