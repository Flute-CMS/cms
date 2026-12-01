<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use DateTimeImmutable;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\Kpi\Calculator;
use Flute\Core\Moderation\Kpi\Metrics\AuditMetric;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\StaffMetrics;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The staff metric seam: the core's own metrics, declared ones, and a key declared twice. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MetricsTest extends KpiCase
{
    public function test_declared_metrics_join_the_core_ones_and_a_second_declaration_of_a_key_is_ignored(): void
    {
        $this->boot();
        $surfaces = $this->app->get(SurfaceRegistry::class);
        $surfaces->add(
            SurfaceKeys::STAFF_METRIC,
            new FakeMetric('test.done', \Flute\Core\Moderation\Contracts\StaffMetric::SECONDS),
        );
        $surfaces->add(SurfaceKeys::STAFF_METRIC, new FakeMetric(StaffMetrics::PLAY));
        $metrics = $this->app->get(StaffMetrics::class);
        $metrics->forget();

        $all = $metrics->all();
        foreach ([
            StaffMetrics::PLAY,
            StaffMetrics::ACTIVE_DAYS,
            StaffMetrics::SITE,
            StaffMetrics::TAKEN,
            StaffMetrics::HANDLED,
            'test.done',
        ] as $key) {
            self::assertArrayHasKey($key, $all);
        }
        self::assertSame('count', $metrics->unit('test.done'), 'the first declaration stays');
        self::assertNotInstanceOf(
            FakeMetric::class,
            $all[StaffMetrics::PLAY],
            'the core\'s own metric is not replaced',
        );
    }

    public function test_queue_work_and_site_moderation_are_read_from_the_journal_in_one_query(): void
    {
        $this->boot();
        $admin = $this->staff();
        $other = $this->staff();
        $at = new DateTimeImmutable(self::lastWeek()[0] . ' 12:00');
        $log = static fn(int $actor, string $action, string $entity, ?string $id) => db()
            ->insert('audit_logs')
            ->values([
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $id,
                'actor_id' => $actor,
                'created_at' => $at,
            ])
            ->run();
        $log($admin->id, InboxHistory::TAKEN, 'inbox', 'queue_a:4');
        $log($admin->id, InboxHistory::ACTION, 'inbox', 'queue_a:4');
        $log($admin->id, InboxHistory::ACTION, 'inbox', 'queue_b:9');
        $log($other->id, InboxHistory::ACTION, 'inbox', 'queue_b:10');
        $log($admin->id, 'moderation.restriction.created', 'write_restriction', '3');
        $log($admin->id, 'discussion.comment.hidden', 'comment', '8');
        $log($admin->id, 'profile.updated', 'user', '1');

        [$from, $to] = Periods::bounds(...self::lastWeek());
        $metrics = $this->app->get(StaffMetrics::class);
        $read = static fn(string $key): array => $metrics->get($key)->values(
            [$admin->id, $other->id],
            $from,
            $to,
            null,
        );
        self::assertSame([$admin->id => 1], $read(StaffMetrics::TAKEN));
        self::assertSame([$admin->id => 2, $other->id => 1], $read(StaffMetrics::HANDLED) + []);
        self::assertSame([$admin->id => 2], $read(StaffMetrics::SITE));
        self::assertSame(
            [$admin->id => 1],
            ( new AuditMetric('x.y', 'x', [InboxHistory::ACTION], 'inbox', 'queue_a:') )->values(
                [$admin->id, $other->id],
                $from,
                $to,
                null,
            ),
            'one queue of the workplace',
        );
        db()
            ->delete('audit_logs')
            ->where('actor_id', 'IN', new \Cycle\Database\Injection\Parameter([$admin->id, $other->id]))
            ->run();
    }

    public function test_time_and_active_days_come_from_the_daily_play_totals(): void
    {
        $this->boot();
        $admin = $this->staff();
        $player = player_for_user($admin);
        [$first] = self::lastWeek();
        foreach ([0, 1, 1] as $i => $shift) {
            db()
                ->insert('player_daily_time')
                ->values([
                    'player_id' => $player->id,
                    'server_id' => 900 + $i,
                    'day' => date('Y-m-d', strtotime($first . " +{$shift} days")),
                    'seconds' => 600,
                    'sessions' => 1,
                ])
                ->run();
        }
        [$from, $to] = Periods::bounds(...self::lastWeek());
        $metrics = $this->app->get(StaffMetrics::class);
        $days = $metrics->get(StaffMetrics::ACTIVE_DAYS)->values([$admin->id], $from, $to, null);
        $onOne = $metrics->get(StaffMetrics::ACTIVE_DAYS)->values([$admin->id], $from, $to, [901]);
        $row = $this->app->get(Calculator::class)->rows($from, $to)[$admin->id] ?? null;
        db()->delete('player_daily_time')->where('player_id', $player->id)->run();

        self::assertSame([$admin->id => 2], $days);
        self::assertSame([$admin->id => 1], $onOne, 'narrowed to a server');
        self::assertNotNull($row);
    }
}
