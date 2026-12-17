<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\StaffMember;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Kpi\Calculator;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\StaffMetrics;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Rows out of the shared metrics: the norm each member gets, its verdict, and who is not rated. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CalculatorTest extends KpiCase
{
    /** @return array<int, array<string, mixed>> */
    private function rows(int $server = 0): array
    {
        [$from, $to] = Periods::bounds(...self::lastWeek());

        return $this->app->get(Calculator::class)->rows($from, $to, $server);
    }

    public function test_conditions_at_least_at_most_and_a_share_rate_each_member(): void
    {
        $this->boot();
        $good = $this->staff();
        $lazy = $this->staff();
        $harsh = $this->staff();
        $this->norm([
            ['metric' => 'test.done', 'op' => '>=', 'value' => 10],
            ['metric' => 'test.undone', 'op' => '<=', 'value' => 20, 'per' => 'test.issued'],
        ], 500);
        foreach ([[$good, 12, 10, 1], [$lazy, 3, 0, 0], [$harsh, 15, 10, 5]] as [$user, $done, $issued, $undone]) {
            $this->set('test.done', $user, $done);
            $this->set('test.issued', $user, $issued);
            $this->set('test.undone', $user, $undone);
        }

        $rows = $this->rows();
        self::assertTrue($rows[$good->id]['met']);
        self::assertSame(500.0, $rows[$good->id]['reward']);
        self::assertFalse($rows[$good->id]['warn']);
        // Nothing issued: a share over zero counts as kept, the count alone fails the norm.
        self::assertFalse($rows[$lazy->id]['met']);
        self::assertTrue($rows[$lazy->id]['checks'][1]['ok']);
        self::assertTrue($rows[$lazy->id]['warn'], 'a missed norm proposes a warning');
        self::assertNull($rows[$lazy->id]['reward']);
        // 50 % of the punishments undone: one failed condition is enough.
        self::assertFalse($rows[$harsh->id]['met']);
        self::assertSame(50.0, $rows[$harsh->id]['checks'][1]['actual']);
        self::assertSame(['test.done' => 12, 'test.undone' => 1, 'test.issued' => 10], $rows[$good->id]['values']);
    }

    public function test_the_most_exact_norm_wins_and_without_one_a_row_is_not_rated(): void
    {
        $this->boot();
        $senior = $this->staff('senior');
        $junior = $this->staff('junior');
        $this->set('test.done', $senior, 5);
        $this->set('test.done', $junior, 5);
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 1]]);
        $this->norm(
            [['metric' => 'test.done', 'op' => '>=', 'value' => 9]],
            group: (string) $this->roles['senior']->id,
        );
        $this->norm(
            [['metric' => 'test.done', 'op' => '>=', 'value' => 3]],
            group: (string) $this->roles['senior']->id,
            server: 7,
        );

        $rows = $this->rows();
        self::assertFalse($rows[$senior->id]['met'], 'the group\'s own norm, not the general one');
        self::assertTrue($rows[$junior->id]['met'], 'the general norm');
        self::assertTrue($this->rows(7)[$senior->id]['met'], 'the group on this server beats the group anywhere');

        db()->delete('staff_norms')->run();
        self::assertSame(StaffPeriodRow::NO_NORM, $this->rows()[$junior->id]['skip']);
        self::assertNull($this->rows()[$junior->id]['met']);
    }

    public function test_with_a_report_per_server_site_work_is_rated_only_over_every_server(): void
    {
        $this->boot();
        config()->set('staff_kpi.per_server', true);
        $admin = $this->staff();
        $this->set('test.done', $admin, 5);
        db()
            ->insert('audit_logs')
            ->values([
                'action' => 'moderation.restriction.created',
                'entity' => 'write_restriction',
                'entity_id' => '3',
                'actor_id' => $admin->id,
                'created_at' => new DateTimeImmutable(self::lastWeek()[0] . ' 12:00'),
            ])
            ->run();
        $site = [['metric' => StaffMetrics::SITE, 'op' => '>=', 'value' => 1]];
        $this->norm($site, 10.0);

        self::assertSame(10.0, $this->rows()[$admin->id]['reward'], 'the period over every server pays site work');
        self::assertSame(
            StaffPeriodRow::NO_NORM,
            $this->rows(7)[$admin->id]['skip'],
            'site work is not paid per server',
        );

        $this->norm($site, 10.0, server: 7);
        self::assertSame(StaffPeriodRow::NO_NORM, $this->rows(7)[$admin->id]['skip'], 'not even by its own norm');

        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 1]], 5.0, server: 8);
        self::assertSame(5.0, $this->rows(8)[$admin->id]['reward']);
        db()->delete('audit_logs')->where('actor_id', $admin->id)->run();
    }

    public function test_with_a_report_per_server_a_norm_over_every_server_rates_each_server_by_its_server_work(): void
    {
        $this->boot();
        config()->set('staff_kpi.per_server', true);
        $admin = $this->staff();
        $this->set('test.done', $admin, 5);
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 3]], 500.0);

        self::assertSame(500.0, $this->rows(7)[$admin->id]['reward'], 'a server without a norm of its own');
        self::assertSame(StaffPeriodRow::NO_NORM, $this->rows()[$admin->id]['skip'], 'server work is not read there');

        db()->delete('staff_norms')->run();
        $this->norm([
            ['metric' => 'test.done', 'op' => '>=', 'value' => 3],
            ['metric' => StaffMetrics::SITE, 'op' => '>=', 'value' => 1],
        ], 500.0);
        $row = $this->rows(7)[$admin->id];
        self::assertSame(500.0, $row['reward'], 'site conditions wait for the period over every server');
        self::assertSame(['test.done'], array_column($row['norm']['conditions'], 'metric'));
        $all = $this->rows()[$admin->id];
        self::assertSame([StaffMetrics::SITE], array_column($all['norm']['conditions'], 'metric'));
        self::assertFalse($all['met'], 'no site work done');

        db()->delete('staff_norms')->run();
        $this->norm(
            [['metric' => StaffMetrics::SITE, 'op' => '>=', 'value' => 1]],
            group: (string) $this->roles['junior']->id,
        );
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 3]], 7.0, server: 7);
        self::assertSame(7.0, $this->rows(7)[$admin->id]['reward'], 'a norm with nothing to rate here is passed over');
    }

    public function test_a_norm_left_with_only_ceilings_in_a_period_is_not_rated_there(): void
    {
        $this->boot();
        config()->set('staff_kpi.per_server', true);
        $admin = $this->staff();
        $this->norm([
            ['metric' => 'test.done', 'op' => '>=', 'value' => 20],
            ['metric' => StaffMetrics::SITE, 'op' => '<=', 'value' => 2],
        ], 500.0);

        $all = $this->rows()[$admin->id];
        self::assertSame(StaffPeriodRow::NO_NORM, $all['skip'], 'doing nothing keeps a ceiling');
        self::assertNull($all['reward']);
        self::assertFalse($this->rows(7)[$admin->id]['met'], 'the server still rates its floor');

        config()->set('staff_kpi.per_server', false);
        db()->delete('staff_norms')->run();
        $this->norm([['metric' => 'test.undone', 'op' => '<=', 'value' => 2]], 500.0);
        self::assertSame(StaffPeriodRow::NO_NORM, $this->rows()[$admin->id]['skip']);
    }

    public function test_the_running_numbers_over_every_server_rate_each_server_as_its_period_will(): void
    {
        $this->boot();
        config()->set('staff_kpi.per_server', true);
        $admin = $this->staff();
        $servers = [];
        try {
            foreach (['KPI-A', 'KPI-B'] as $i => $name) {
                $server = new Server();
                $server->name = $name . '-' . bin2hex(random_bytes(2));
                $server->ip = '127.0.0.1';
                $server->port = 27100 + $i;
                $server->mod = '730';
                $server->enabled = true;
                $server->save();
                $servers[] = $server;
            }
            $this->set('test.done', $admin, 25);
            FakeMetric::$values['test.done#' . $servers[0]->id][$admin->id] = 15;
            FakeMetric::$values['test.done#' . $servers[1]->id][$admin->id] = 10;
            $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 20]], 500.0);

            [$from, $to] = Periods::bounds(...self::lastWeek());
            $row = $this->app->get(Calculator::class)->overall($from, $to)[$admin->id];
            self::assertFalse($row['met'], '15 h and 10 h each miss 20 h, as their periods will');
            self::assertSame(25, $row['values']['test.done'], 'the numbers are the whole');
            $mine = array_values(array_filter($row['checks'], static fn(array $c): bool => in_array(
                $c['server'] ?? null,
                [$servers[0]->name, $servers[1]->name],
                true,
            )));
            self::assertSame([15.0, 10.0], array_column($mine, 'actual'));
            self::assertSame([false, false], array_column($mine, 'ok'));
            self::assertFalse($this->app->get(Live::class)->team()[$admin->id]['met'], 'the running period is that');
        } finally {
            foreach ($servers as $server) {
                $server->delete();
            }
        }
    }

    public function test_a_split_metric_pays_server_work_per_server_and_site_work_once(): void
    {
        $this->boot();
        config()->set('staff_kpi.per_server', true);
        $admin = $this->staff();
        $this->set('test.split', $admin, 4);
        $this->set('test.split@site', $admin, 10);
        $this->norm([['metric' => 'test.split', 'op' => '>=', 'value' => 10]], 100.0);

        self::assertSame(4, $this->rows(7)[$admin->id]['values']['test.split']);
        self::assertFalse($this->rows(7)[$admin->id]['met'], 'work over every server is not counted on each server');
        self::assertSame(10, $this->rows()[$admin->id]['values']['test.split']);
        self::assertSame(100.0, $this->rows()[$admin->id]['reward'], 'it is paid once, over every server');

        config()->set('staff_kpi.per_server', false);
        self::assertSame(14, $this->rows()[$admin->id]['values']['test.split'], 'one report: all of it');
    }

    public function test_a_failing_metric_is_no_data_and_the_others_are_still_counted(): void
    {
        $this->boot();
        $one = $this->staff();
        $two = $this->staff();
        $this->set('test.done', $one, 4);
        $this->norm([
            ['metric' => 'test.done', 'op' => '>=', 'value' => 1],
            ['metric' => 'test.broken', 'op' => '>=', 'value' => 1],
        ]);

        $rows = $this->rows();
        self::assertSame(4, $rows[$one->id]['values']['test.done']);
        self::assertNull($rows[$one->id]['values']['test.broken']);
        self::assertSame(StaffPeriodRow::NO_DATA, $rows[$one->id]['skip']);
        self::assertNull($rows[$one->id]['met']);
        // One read per metric for the whole roster, whatever the number of norms naming it.
        self::assertSame(1, FakeMetric::$reads['test.done']);
        self::assertArrayHasKey($two->id, $rows);
    }

    public function test_a_newcomer_and_someone_who_left_are_not_rated(): void
    {
        $this->boot();
        [, $last] = self::lastWeek();
        $old = $this->staff();
        $new = $this->staff();
        $gone = $this->staff();
        $this->joined($new, $last . ' 10:00');
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 1]]);
        db()->delete('user_roles')->where('user_id', $gone->id)->run();
        db()
            ->insert('staff_members')
            ->values([
                'user_id' => $gone->id,
                'left_at' => new DateTimeImmutable($last . ' 09:00'),
            ])
            ->run();
        $this->app->get(\Flute\Core\Moderation\Kpi\Roster::class)->forget();

        $rows = $this->rows();
        self::assertNull($rows[$old->id]['skip']);
        self::assertSame(StaffPeriodRow::NEWCOMER, $rows[$new->id]['skip']);
        self::assertFalse($rows[$new->id]['warn']);
        self::assertSame(StaffPeriodRow::LEFT, $rows[$gone->id]['skip']);

        config()->set('staff_kpi.newcomer_days', 0);
        self::assertNull($this->rows()[$new->id]['skip'], 'the newcomer term is a setting');
    }

    public function test_time_without_any_session_on_the_servers_is_unknown_not_zero(): void
    {
        $this->boot();
        $admin = $this->staff();
        $this->norm([['metric' => StaffMetrics::PLAY, 'op' => '>=', 'value' => 3600]]);
        [$first] = self::lastWeek();
        db()->delete('player_daily_time')->where('day', '>=', $first)->run();

        $row = $this->rows()[$admin->id];
        self::assertNull($row['values'][StaffMetrics::PLAY]);
        self::assertSame(StaffPeriodRow::NO_DATA, $row['skip']);
    }

    public function test_staff_are_the_holders_of_the_chosen_roles_and_their_dates_are_kept(): void
    {
        $this->boot();
        $admin = $this->staff();
        $outsider = $this->manager();
        $rows = $this->rows();
        self::assertArrayHasKey($admin->id, $rows);
        self::assertArrayNotHasKey($outsider->id, $rows);
        self::assertSame((string) $this->roles['junior']->id, $rows[$admin->id]['group']);

        db()->insert('user_roles')->values(['user_id' => $admin->id, 'role_id' => $this->roles['senior']->id])->run();
        $this->app->get(\Flute\Core\Moderation\Kpi\Roster::class)->forget();
        self::assertSame(
            (string) $this->roles['senior']->id,
            $this->rows()[$admin->id]['group'],
            'the senior role is the group',
        );

        $roster = $this->app->get(\Flute\Core\Moderation\Kpi\Roster::class);
        $roster->track($admin, [$this->roles['senior']->id], []);
        self::assertNull(StaffMember::findOne(['userId' => $admin->id]), 'another staff role on top: no move to keep');
        db()->delete('user_roles')->where('user_id', $admin->id)->run();
        $roster->forget();
        $roster->track($admin, [], [$this->roles['senior']->id, $this->roles['junior']->id]);
        $gone = StaffMember::findOne(['userId' => $admin->id]);
        self::assertNotNull($gone);
        self::assertNotNull($gone->leftAt, 'left the staff');
        db()->insert('user_roles')->values(['user_id' => $admin->id, 'role_id' => $this->roles['junior']->id])->run();
        $roster->forget();
        $roster->track($admin, [$this->roles['junior']->id], []);
        $member = StaffMember::findOne(['userId' => $admin->id]);
        self::assertNotNull($member);
        self::assertNull($member->leftAt);
        self::assertNotNull($member->joinedAt, 'came back: a newcomer again');
    }

    public function test_without_chosen_roles_only_admin_or_moderation_rights_make_staff(): void
    {
        $this->boot();
        config()->set('staff_kpi.roles', []);
        $player = $this->manager('phpunit.player.right');
        $admin = $this->manager('moderation.notes');
        $roster = $this->app->get(\Flute\Core\Moderation\Kpi\Roster::class);
        $roster->forget();

        self::assertFalse($roster->isStaff($player), 'a player role with its own rights is not staff');
        self::assertTrue($roster->isStaff($admin));
    }
}
