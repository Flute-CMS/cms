<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use DateTimeImmutable;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Events\StaffPeriodClosed;
use Flute\Core\Moderation\Kpi\Closing;
use Flute\Core\Moderation\Kpi\KpiDenied;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Norms;
use Flute\Core\Moderation\Kpi\Tasks;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Drafts made once, recounted while open, decided by someone else, closed and paid once. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PeriodTest extends KpiCase
{
    private function row(StaffPeriod $period, User $user): StaffPeriodRow
    {
        $row = StaffPeriodRow::findOne(['periodId' => $period->id, 'userId' => $user->id]);
        self::assertInstanceOf(StaffPeriodRow::class, $row);

        return $row;
    }

    private function grants(): int
    {
        return db()->select('id')->from('balance_histories')->where('source', Closing::SOURCE)->count();
    }

    public function test_the_daily_task_makes_one_draft_and_none_without_staff(): void
    {
        $this->boot();
        $tasks = $this->app->get(Tasks::class);
        self::assertSame([], $tasks->draft(), 'nobody on the staff: no period');
        self::assertCount(0, StaffPeriod::findAll());

        $this->staff();
        self::assertCount(1, $tasks->draft());
        self::assertSame([], $tasks->draft(), 'the second run the same day makes nothing');
        self::assertCount(1, StaffPeriod::findAll());
        [$first, $last] = self::lastWeek();
        self::assertSame(
            $this->periods()->create($first, $last)?->id,
            StaffPeriod::findOne([])?->id,
            'by hand: the same period',
        );

        config()->set('staff_kpi.per_server', true);
        self::assertCount(
            \Flute\Core\Database\Entities\Server::query()->count(),
            $tasks->draft(),
            'a draft per server',
        );
    }

    public function test_days_another_period_of_the_server_covers_are_refused(): void
    {
        $this->boot();
        $this->staff();
        [$first, $last] = self::lastWeek();
        self::assertNotNull($this->periods()->create($first, $last));
        // Back, not forward: on a Monday last week ends yesterday, and a day later would be refused as not over yet.
        $shifted = static fn(string $day): string => (new DateTimeImmutable($day))
            ->modify('-1 day')
            ->format('Y-m-d');

        try {
            $this->periods()->create($shifted($first), $shifted($last));
            self::fail('a second bonus for the same days');
        } catch (KpiDenied $e) {
            self::assertSame('overlap', $e->reason);
        }
        self::assertCount(1, StaffPeriod::findAll());
    }

    public function test_a_period_of_days_not_over_is_refused(): void
    {
        $this->boot();
        $this->staff();
        $this->expectException(KpiDenied::class);
        $this->periods()->create(date('Y-m-d', strtotime('-2 days')), date('Y-m-d'));
    }

    public function test_a_recount_keeps_decisions_whose_verdict_stayed(): void
    {
        $this->boot();
        $stays = $this->staff();
        $moves = $this->staff();
        $manager = $this->manager(KpiPolicy::MANAGE);
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 5]], 100);
        $this->set('test.done', $stays, 9);
        $this->set('test.done', $moves, 9);
        $period = $this->periods()->create(...self::lastWeek());
        foreach ([$stays, $moves] as $user) {
            $this->periods()->decide(
                $this->row($period, $user),
                StaffPeriodRow::APPROVED,
                '80',
                null,
                'ok',
                $manager->id,
            );
        }

        $this->set('test.done', $moves, 2);
        $this->set('test.done', $stays, 11);
        $this->periods()->recompute($period);
        $kept = $this->row($period, $stays);
        self::assertSame([StaffPeriodRow::APPROVED, 80.0, 11], [
            $kept->decision,
            $kept->reward,
            $kept->values['test.done'],
        ]);
        $reset = $this->row($period, $moves);
        self::assertSame([StaffPeriodRow::PENDING, false, null, true], [
            $reset->decision,
            $reset->normMet,
            $reset->reward,
            $reset->warn,
        ]);
    }

    public function test_a_day_that_does_not_exist_is_refused(): void
    {
        $this->boot();
        $this->staff();

        try {
            $this->periods()->create('2001-02-27', '2001-02-31');
            self::fail('no 31 February');
        } catch (KpiDenied $e) {
            self::assertSame('days', $e->reason);
        }
    }

    public function test_a_bonus_that_is_not_a_number_is_refused(): void
    {
        $this->boot();

        try {
            $this->app->get(Norms::class)->save(null, [
                'conditions' => [['metric' => 'test.done', 'op' => '>=', 'value' => 1]],
                'reward' => 'abc',
            ]);
            self::fail('a bonus of "abc"');
        } catch (KpiDenied $e) {
            self::assertArrayHasKey('reward', $e->errors);
        }
    }

    public function test_a_recount_after_the_ceiling_went_down_keeps_no_bonus_above_it(): void
    {
        $this->boot();
        $admin = $this->staff();
        $manager = $this->manager(KpiPolicy::MANAGE);
        $norm = $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 1]], 100);
        $this->set('test.done', $admin, 3);
        $period = $this->periods()->create(...self::lastWeek());
        $this->periods()->decide($this->row($period, $admin), StaffPeriodRow::APPROVED, '90', null, null, $manager->id);

        $this->app->get(Norms::class)->save($norm, [
            'group' => $norm->groupKey,
            'server' => $norm->serverId,
            'conditions' => $norm->conditions,
            'reward' => 40,
        ]);
        $this->periods()->recompute($period);
        $row = $this->row($period, $admin);
        self::assertSame([StaffPeriodRow::APPROVED, 40.0], [$row->decision, $row->reward]);
    }

    public function test_nobody_decides_their_own_row_and_the_bonus_stays_under_the_norm(): void
    {
        $this->boot();
        $boss = $this->staff('senior');
        $boss->addRole($this->roleWith(KpiPolicy::PAYOUT, KpiPolicy::MANAGE, KpiPolicy::VIEW));
        $boss->save();
        $admin = $this->staff();
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 1]], 100);
        $this->set('test.done', $boss, 3);
        $this->set('test.done', $admin, 3);
        $period = $this->periods()->create(...self::lastWeek());
        $policy = $this->app->get(KpiPolicy::class);

        self::assertFalse($policy->decide($boss, $this->row($period, $boss)), 'own row');
        self::assertTrue($policy->decide($boss, $this->row($period, $admin)));
        self::assertContains(
            (string) __('staff_kpi.denied.own_row'),
            $this->app->get(Closing::class)->blockers($period, $boss),
        );

        try {
            $this->periods()->decide(
                $this->row($period, $admin),
                StaffPeriodRow::APPROVED,
                '150',
                null,
                null,
                $boss->id,
            );
            self::fail('above the ceiling');
        } catch (KpiDenied $e) {
            self::assertSame('reward', $e->reason);
        }
        self::assertSame(100.0, $this->row($period, $admin)->reward);
    }

    public function test_closing_pays_once_through_the_wallet_records_warnings_and_tells_everyone(): void
    {
        $this->boot();
        $good = $this->staff();
        $bad = $this->staff();
        $none = $this->staff('junior', false);
        $payer = $this->manager(KpiPolicy::PAYOUT, KpiPolicy::MANAGE, KpiPolicy::VIEW);
        $viewer = $this->manager(KpiPolicy::VIEW, KpiPolicy::MANAGE);
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 5]], 100);
        $this->set('test.done', $good, 6);
        $this->set('test.done', $bad, 1);
        $this->set('test.done', $none, 7);
        $period = $this->periods()->create(...self::lastWeek());
        $closing = $this->app->get(Closing::class);

        self::assertSame(
            [translation()->trans('staff_kpi.denied.undecided', ['n' => 3])],
            $closing->blockers($period, $payer),
        );
        self::assertNotSame([], $closing->blockers($period, $viewer), 'without the payout right');
        $this->periods()->decide($this->row($period, $good), StaffPeriodRow::APPROVED, null, null, null, $payer->id);
        $this->periods()->decide(
            $this->row($period, $bad),
            StaffPeriodRow::APPROVED,
            null,
            null,
            'twice late',
            $payer->id,
        );
        $this->periods()->decide($this->row($period, $none), StaffPeriodRow::SKIPPED, null, null, null, $payer->id);
        self::assertSame([], $closing->blockers($period, $payer));
        $balance = (float) $good->balance;

        $keeper = new FakeWarner();
        $this->app->get(\Flute\Core\Surfaces\SurfaceRegistry::class)->add(
            \Flute\Core\Surfaces\SurfaceKeys::STAFF_WARNER,
            $keeper,
        );
        $event = $closing->close($period, $payer);
        self::assertSame(
            [Closing::warnOrigin($period->id, $bad->id)],
            array_keys($keeper->given),
            'the approved warning goes to its keeper',
        );
        self::assertSame($payer->id, $keeper->given[Closing::warnOrigin($period->id, $bad->id)]['by']);
        self::assertSame([3, 2, 100.0, 1], [$event->rows, $event->normMet, $event->rewardsTotal, $event->warns]);
        self::assertSame(1, $this->grants());
        self::assertEqualsWithDelta($balance + 100, (float) User::findByPK($good->id)->balance, 0.001);
        self::assertSame(StaffPeriod::CLOSED, StaffPeriod::findByPK($period->id)->status);
        self::assertCount(1, array_filter(
            $this->events,
            static fn(object $e): bool => $e instanceof StaffPeriodClosed,
        ));
        self::assertCount(1, db()->select('id')->from('notifications')->where('user_id', $bad->id)->fetchAll());

        try {
            $closing->close(StaffPeriod::findByPK($period->id), $payer);
            self::fail('closed twice');
        } catch (KpiDenied) {
            $this->addToAssertionCount(1);
        }
        self::assertCount(1, $keeper->given, 'no second warning');
        self::assertSame(1, $this->grants());
        self::assertCount(1, array_filter(
            $this->events,
            static fn(object $e): bool => $e instanceof StaffPeriodClosed,
        ));

        $this->expectException(KpiDenied::class);
        $this->periods()->recompute(StaffPeriod::findByPK($period->id));
    }

    public function test_a_period_still_running_cannot_be_closed(): void
    {
        $this->boot();
        $this->staff();
        $payer = $this->manager(KpiPolicy::PAYOUT);
        $period = new StaffPeriod();
        $period->startsOn = date('Y-m-d', strtotime('-3 days'));
        $period->endsOn = date('Y-m-d', strtotime('+3 days'));
        $period->save();

        self::assertFalse($this->app->get(KpiPolicy::class)->close($payer, $period));
        self::assertSame(
            [(string) __('staff_kpi.denied.not_over')],
            $this->app->get(Closing::class)->blockers($period, $payer),
        );
    }

    public function test_a_decision_checks_the_bonus_against_the_norm_stored_now(): void
    {
        $this->boot();
        $admin = $this->staff();
        $manager = $this->manager(KpiPolicy::MANAGE);
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 1]], 100);
        $this->set('test.done', $admin, 3);
        $period = $this->periods()->create(...self::lastWeek());
        $stale = $this->row($period, $admin);
        db()->update('staff_period_rows', ['norm' => json_encode(['reward' => 40])], ['id' => $stale->id])->run();

        try {
            $this->periods()->decide($stale, StaffPeriodRow::APPROVED, '90', null, null, $manager->id);
            self::fail('a bonus above the stored ceiling');
        } catch (KpiDenied $e) {
            self::assertSame('reward', $e->reason);
        }
    }

    public function test_a_norm_for_a_group_that_is_not_staff_is_refused(): void
    {
        $this->boot();

        try {
            $this->app->get(Norms::class)->save(null, [
                'group' => '999999',
                'conditions' => [['metric' => 'test.done', 'op' => '>=', 'value' => 1]],
            ]);
            self::fail('a norm for an unknown group');
        } catch (KpiDenied $e) {
            self::assertArrayHasKey('group', $e->errors);
        }
    }
}
