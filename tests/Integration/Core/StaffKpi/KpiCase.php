<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\StaffNorm;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Contracts\StaffMetric;
use Flute\Core\Moderation\Events\StaffPeriodClosed;
use Flute\Core\Moderation\Kpi\Norms;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\Roster;
use Flute\Core\Moderation\Kpi\StaffMetrics;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;

/** Staff numbers over metrics the test sets by hand; the staff are two roles of the test. */
abstract class KpiCase extends IntegrationTestCase
{
    use ModerationHarness {
        account as protected;
        actAs as protected;
        open as protected;
    }

    protected const TABLES = ['staff_period_rows', 'staff_periods', 'staff_norms', 'staff_members'];

    protected App $app;

    /** @var array<string, Role> */
    protected array $roles = [];

    /** @var list<int> */
    private array $players = [];

    /** @var list<object> */
    protected array $events = [];

    protected function tearDown(): void
    {
        try {
            $in = static fn(array $ids): Parameter => new Parameter($ids === [] ? [0] : $ids);
            foreach (self::TABLES as $table) {
                db()->delete($table)->run();
            }
            db()->delete('audit_logs')->where('action', 'LIKE', 'staff_kpi.%')->run();
            db()->delete('player_identities')->where('player_id', 'IN', $in($this->players))->run();
            db()->delete('players')->where('id', 'IN', $in($this->players))->run();
            $users = array_values(array_map(
                static fn(object $u): int => $u->id,
                array_filter($this->created, static fn(object $o): bool => $o instanceof User),
            ));
            db()->delete('balance_histories')->where('user_id', 'IN', $in($users))->run();
            $this->dropCreated();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }
        FakeMetric::$values = [];
        FakeMetric::$reads = [];
        parent::tearDown();
    }

    protected function boot(string $uri = '/'): App
    {
        $this->app = $this->bootApp($uri);
        $this->app->get(DatabaseConnection::class)->getOrm();
        foreach (self::TABLES as $table) {
            db()->delete($table)->run();
        }
        config()->set('auth.step_up_enabled', false);
        config()->set('staff_kpi.cache_seconds', 0);
        config()->set('staff_kpi.columns', []);
        config()->set('staff_kpi.newcomer_days', 7);

        $surfaces = $this->app->get(SurfaceRegistry::class);
        foreach (['test.done', 'test.issued', 'test.undone'] as $key) {
            $surfaces->add(SurfaceKeys::STAFF_METRIC, new FakeMetric($key));
        }
        $surfaces->add(SurfaceKeys::STAFF_METRIC, new FakeMetric('test.hours', StaffMetric::SECONDS));
        $surfaces->add(SurfaceKeys::STAFF_METRIC, new FakeMetric('test.broken', broken: true));
        $surfaces->add(SurfaceKeys::STAFF_METRIC, new FakeSplitMetric('test.split'));
        $this->app->get(StaffMetrics::class)->forget();

        // Two staff roles of the test, senior first; the database may hold other roles with permissions.
        foreach (['senior' => 60, 'junior' => 50] as $name => $priority) {
            $role = new Role();
            $role->name = 'phpunit_kpi_' . $name . '_' . bin2hex(random_bytes(2));
            $role->priority = $priority;
            $role->save();
            $this->created[] = $role;
            $this->roles[$name] = $role;
        }
        config()->set('staff_kpi.roles', [$this->roles['senior']->id, $this->roles['junior']->id]);
        $this->app->get(Roster::class)->forget();
        events()->addListener(StaffPeriodClosed::NAME, function (object $event): void {
            $this->events[] = $event;
        });

        return $this->app;
    }

    protected function staff(string $role = 'junior', bool $player = true): User
    {
        $user = $this->account(1);
        db()->insert('user_roles')->values(['user_id' => $user->id, 'role_id' => $this->roles[$role]->id])->run();
        $this->app->get(Roster::class)->forget();
        if ($player) {
            $this->player($user);
        }

        return $user;
    }

    protected function manager(string ...$rights): User
    {
        return $this->account(90, ...$rights);
    }

    protected function player(User $owner): Player
    {
        $players = $this->app->get(PlayerService::class);
        $player = $players->findOrCreate(
            new IdentityRef('steam', '7656119' . random_int(8000000000, 8999999999)),
            'PHPUnit',
        );
        self::assertInstanceOf(Player::class, $player);
        $this->players[] = $player->id;
        self::assertNotNull($players->attach($player, new IdentityRef('user', (string) $owner->id)));

        return $player;
    }

    protected function set(string $metric, User $user, int $value): void
    {
        FakeMetric::$values[$metric][$user->id] = $value;
    }

    /** @param list<array<string, mixed>> $conditions */
    protected function norm(
        array $conditions,
        ?float $reward = null,
        string $group = '',
        int $server = 0,
        bool $warn = true,
    ): StaffNorm {
        return $this->app->get(Norms::class)->save(null, [
            'group' => $group,
            'server' => $server,
            'conditions' => $conditions,
            'reward' => $reward,
            'warn' => $warn,
        ]);
    }

    /** @return array{0: string, 1: string} the last full week before today */
    protected static function lastWeek(): array
    {
        return Periods::previous();
    }

    protected function periods(): Periods
    {
        return $this->app->get(Periods::class);
    }

    /** Makes the account a member since the given day (a role row keeps no date). */
    protected function joined(User $user, string $when): void
    {
        db()
            ->insert('staff_members')
            ->values(['user_id' => $user->id, 'joined_at' => new DateTimeImmutable($when)])
            ->run();
    }

    protected function roleWith(string ...$rights): Role
    {
        $role = new Role();
        $role->name = 'phpunit_kpi_rights_' . bin2hex(random_bytes(2));
        $role->priority = 10;
        $role->save();
        $this->created[] = $role;
        foreach ($rights as $right) {
            $role->addPermission($this->permission($right));
        }
        $role->save();

        return $role;
    }

    protected function permission(string $name): Permission
    {
        $permission = Permission::query()->where(['name' => $name])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);

        return $permission;
    }
}
