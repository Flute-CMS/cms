<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Roles\Handlers\ReorderRolesAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Http\Controllers\ResourceApiController;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Two creators placing a role at once: the second reads and moves ranks only after the first committed,
 * so each new role keeps a rank of its own.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RoleRankRaceTest extends IntegrationTestCase
{
    private const RANK = 5;

    protected static function ownedTables(): array
    {
        return ['roles'];
    }

    public function test_two_creators_at_once_take_two_ranks_one_after_the_other(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        // The workers move every rank from RANK up: the site's own roles get theirs back after the test.
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);
        $prefix = 'phpunit_rank_race_' . bin2hex(random_bytes(3)) . '_';
        $startAt = microtime(true) + 1.5;
        $worker = __DIR__ . '/../Fixtures/role-rank-race-worker.php';
        $procs = [];
        $pipes = [];

        try {
            foreach (['a' => 0.0, 'b' => 0.3] as $name => $delay) {
                $procs[$name] = proc_open(
                    [PHP_BINARY, $worker, (string) ( $startAt + $delay ), $prefix . $name, (string) self::RANK, '1000'],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes[$name],
                );
            }

            $out = [];
            foreach ($procs as $name => $proc) {
                $out[$name] = trim((string) stream_get_contents($pipes[$name][1]));
                $err = trim((string) stream_get_contents($pipes[$name][2]));
                proc_close($proc);
                self::assertMatchesRegularExpression('/^\d+ [\d.]+ [\d.]+$/', $out[$name], $out[$name] . ' ' . $err);
            }

            [, $aLocked, $aReleased] = array_map('floatval', explode(' ', $out['a']));
            [, $bLocked] = array_map('floatval', explode(' ', $out['b']));
            self::assertLessThan($bLocked, $aLocked);
            self::assertGreaterThan($aReleased, $bLocked, 'the second creator waits for the first to commit');

            $ranks = array_map('intval', array_column(
                db()
                    ->select('name', 'priority')
                    ->from('roles')
                    ->where('name', 'LIKE', $prefix . '%')
                    ->fetchAll(),
                'priority',
                'name',
            ));
            self::assertSame([$prefix . 'a' => self::RANK + 1, $prefix . 'b' => self::RANK], $ranks);
        } finally {
            db()->delete('roles', ['name' => ['LIKE' => $prefix . '%']])->run();
        }
    }

    public function test_an_actor_demoted_while_the_reorder_waits_for_the_lock_moves_nothing(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);
        $prefix = 'phpunit_rank_demote_' . bin2hex(random_bytes(3)) . '_';
        $role = static function (string $name, int $rank, array $permissions = []): Role {
            $role = new Role();
            $role->name = $name;
            $role->priority = $rank;
            foreach ($permissions as $permission) {
                $role->addPermission(Permission::findOne(['name' => $permission]));
            }
            $role->saveOrFail();

            return $role;
        };

        try {
            $own = $role($prefix . 'own', 10, ['admin.roles']);
            $spare = $role($prefix . 'spare', 1);
            $upper = $role($prefix . 'upper', 5);
            $lower = $role($prefix . 'lower', 4);
            $actor = new User();
            $actor->name = $prefix . 'actor';
            $actor->email = $prefix . 'actor@example.test';
            $actor->addRole($own);
            $actor->saveOrFail();
            user()->setCurrentUser($actor, announce: false);
            self::assertSame(10, user()->getHighestPriority());

            $marker = sys_get_temp_dir() . '/flute-rank-boss-' . bin2hex(random_bytes(4));
            $boss = proc_open(
                [
                    PHP_BINARY,
                    __DIR__ . '/../Fixtures/role-demote-worker.php',
                    $marker,
                    (string) $own->id,
                    '1',
                    (string) $spare->id,
                    '10',
                    '800',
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
            @unlink($marker);

            $answer = ( new ReorderRolesAction() )(PageContext::permissive(['order' => [$lower->id, $upper->id]]));
            $returned = microtime(true);

            $out = trim((string) stream_get_contents($pipes[1]));
            $err = trim((string) stream_get_contents($pipes[2]));
            proc_close($boss);
            self::assertMatchesRegularExpression('/^[\d.]+ [\d.]+$/', $out, $out . ' ' . $err);
            [, $bossReleased] = array_map('floatval', explode(' ', $out));
            self::assertGreaterThan($bossReleased, $returned, 'the reorder waited for the boss to commit');

            self::assertFalse($answer->isOk(), 'neither role is below the demoted actor any more');
            $ranks = array_map('intval', array_column(
                db()
                    ->select('name', 'priority')
                    ->from('roles')
                    ->where('name', 'LIKE', $prefix . '%')
                    ->fetchAll(),
                'priority',
                'name',
            ));
            self::assertSame(5, $ranks[$prefix . 'upper']);
            self::assertSame(4, $ranks[$prefix . 'lower']);
        } finally {
            user()->clearCurrentUser();
            db()->delete('users', ['name' => ['LIKE' => $prefix . '%']])->run();
            db()->delete('roles', ['name' => ['LIKE' => $prefix . '%']])->run();
        }
    }

    public function test_a_rank_set_over_the_api_is_freed_for_the_role_and_never_shared(): void
    {
        $this->bootApp('/api/v1/roles/1', 'PATCH')->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);
        $prefix = 'phpunit_rank_api_' . bin2hex(random_bytes(3)) . '_';
        $role = static function (string $name, int $rank): Role {
            $role = new Role();
            $role->name = $name;
            $role->priority = $rank;
            $role->saveOrFail();

            return $role;
        };

        try {
            $role($prefix . 'a', self::RANK);
            $moved = $role($prefix . 'b', self::RANK + 3);
            $request = FluteRequest::create(
                '/api/v1/roles/' . $moved->id,
                'PATCH',
                server: ['CONTENT_TYPE' => 'application/json'],
                content: (string) json_encode(['priority' => self::RANK]),
            );
            $request->attributes->set(
                ApiActor::REQUEST_ATTRIBUTE,
                new ApiActor(
                    1,
                    ['admin.boss'],
                    'PHPUnit',
                    [
                        'roles:write',
                    ],
                ),
            );

            $answer = ( new ResourceApiController() )->update($request, 'roles', (string) $moved->id);

            self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
            $ranks = array_map('intval', array_column(
                db()
                    ->select('name', 'priority')
                    ->from('roles')
                    ->where('name', 'LIKE', $prefix . '%')
                    ->fetchAll(),
                'priority',
                'name',
            ));
            self::assertSame([$prefix . 'a' => self::RANK + 1, $prefix . 'b' => self::RANK], $ranks);
        } finally {
            db()->delete('roles', ['name' => ['LIKE' => $prefix . '%']])->run();
        }
    }
}
