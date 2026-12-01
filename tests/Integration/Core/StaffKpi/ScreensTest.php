<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\StaffKpi;

use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\StaffKpi\Pages\NormListPage;
use Flute\Admin\Packages\StaffKpi\Pages\PeriodListPage;
use Flute\Admin\Packages\StaffKpi\Pages\PeriodPage;
use Flute\Admin\Packages\StaffKpi\Pages\RangePage;
use Flute\Admin\Packages\StaffKpi\Pages\TeamPage;
use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\Packages\StaffKpi\StaffKpiPackage;
use Flute\Admin\Packages\StaffKpi\Surfaces\NormSurface;
use Flute\Admin\Packages\StaffKpi\Surfaces\RowSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\StaffNorm;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\Present;
use Flute\Core\Moderation\Kpi\ProfileCard;
use Flute\Core\Moderation\Kpi\StaffMetrics;
use Flute\Core\Moderation\Kpi\Surfaces\KpiList;
use Flute\Core\Moderation\Kpi\Surfaces\KpiPanel;
use Flute\Core\Moderation\Kpi\Surfaces\KpiTab;
use Flute\Core\Players\Actor;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The period screens, the norm form, the decision form, the tab, the card and the staff workplace. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ScreensTest extends KpiCase
{
    private function render(object $page, array $input = [], array $route = []): string
    {
        return html_entity_decode($this->app->get(ComponentRenderer::class)->render($page->schema(PageContext::permissive(
            $input,
            $route,
        ))));
    }

    /** @param array<string, mixed> $input */
    private function act(object $owner, string $action, array $input, array $route = []): ?ActionResult
    {
        $context = PageContext::permissive($input, $route);

        return $owner->actions($context)->get($action)?->run($context, fn(string $class) => $this->app->get($class));
    }

    private function admin(): void
    {
        $this->app->get(AdminPanel::class)->initialize();
        $this->app->get(AdminPanel::class)->registerPackage(new StaffKpiPackage());
    }

    public function test_a_manager_keeps_norms_on_the_reference_screen(): void
    {
        $this->boot(StaffKpiNav::NORMS);
        $this->actAs($this->manager('admin', KpiPolicy::MANAGE));
        $this->admin();
        $form = new NormSurface();
        $html = (string) $form->render(PageContext::permissive([], []));
        self::assertStringContainsString('name="conditions', $html);
        self::assertMatchesRegularExpression(
            '~<select[^>]*name="conditions\[0\]\[metric\]"[^>]*data-select~',
            $html,
            'a list of a row is the kit\'s own',
        );

        self::assertFalse($this->act($form, 'save', ['conditions' => []])->isOk(), 'a norm without conditions');
        self::assertFalse($this->act($form, 'save', [
            'conditions' => [['metric' => 'nope.metric', 'op' => '>=', 'value' => '1']],
        ])->isOk());
        self::assertTrue($this->act($form, 'save', [
            'group' => (string) $this->roles['junior']->id,
            'server' => '0',
            'conditions' => [
                ['metric' => StaffMetrics::PLAY, 'op' => '>=', 'value' => '7'],
                ['metric' => 'test.undone', 'op' => '<=', 'value' => '20', 'per' => 'test.issued'],
            ],
            'reward' => '250',
            'warn' => '1',
            'active' => '1',
        ])->isOk());
        $norm = StaffNorm::findOne([]);
        self::assertSame(25200.0, (float) $norm->conditions[0]['value'], 'hours on the form, seconds in the norm');
        self::assertSame('test.issued', $norm->conditions[1]['per']);
        self::assertSame(250.0, $norm->reward);

        $list = $this->render(new NormListPage());
        self::assertStringContainsString($this->roles['junior']->name, $list);
        self::assertStringContainsString(translation()->trans('staff_kpi.units.hours', ['n' => 7]), $list);
        self::assertTrue($this->act(new NormListPage(), 'deleteNorm', ['id' => $norm->id])->isOk());
        self::assertNull(StaffNorm::findOne([]));
    }

    public function test_the_period_screen_shows_everyone_decides_by_row_and_closes_behind_the_login(): void
    {
        $this->boot(StaffKpiNav::LIST);
        $admin = $this->staff();
        $other = $this->staff();
        $this->set('test.done', $admin, 9);
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 5]], 100);
        $payer = $this->manager('admin', KpiPolicy::PAYOUT, KpiPolicy::MANAGE, KpiPolicy::VIEW);
        $this->actAs($payer);
        $this->admin();
        $period = $this->periods()->create(...self::lastWeek());

        $list = $this->render(new PeriodListPage());
        self::assertStringContainsString(StaffKpiNav::period($period->id), $list);
        $page = $this->render(new PeriodPage(), [], ['period' => $period->id]);
        self::assertStringContainsString($admin->name, $page);
        self::assertStringContainsString($other->name, $page);
        self::assertStringContainsString((string) __('staff_kpi.verdict.met'), $page);
        self::assertStringContainsString(translation()->trans('staff_kpi.denied.undecided', ['n' => 2]), $page);
        self::assertStringContainsString('staff-kpi-close', $page);

        $close = ( new PeriodPage() )->actions(PageContext::permissive([], ['period' => $period->id]))->get(
            'closePeriod',
        );
        self::assertTrue($close->needsElevation(PageContext::permissive([], [])), 'closing asks to confirm the login');

        $row = StaffPeriodRow::findOne(['periodId' => $period->id, 'userId' => $admin->id]);
        self::assertStringContainsString(
            'name="decision"',
            (string) ( new RowSurface() )->render(PageContext::permissive([
                'id' => $row->id,
            ], [])),
        );
        self::assertTrue($this->act(new RowSurface(), 'decide', [
            'id' => $row->id,
            'decision' => StaffPeriodRow::APPROVED,
            'reward' => '60',
            'comment' => 'good week',
        ])->isOk());
        self::assertSame([60.0, 'good week'], [
            StaffPeriodRow::findByPK($row->id)->reward,
            StaffPeriodRow::findByPK($row->id)->comment,
        ]);
        $rest = StaffPeriodRow::findOne(['periodId' => $period->id, 'userId' => $other->id]);
        self::assertTrue(
            $this->act(
                new PeriodPage(),
                'skipSelected',
                ['selected' => [$rest->id]],
                ['period' => $period->id],
            )->isOk(),
        );
        self::assertSame(StaffPeriodRow::SKIPPED, StaffPeriodRow::findByPK($rest->id)->decision);

        self::assertTrue($this->act(new PeriodPage(), 'closePeriod', [], ['period' => $period->id])->isOk());
        self::assertSame('closed', \Flute\Core\Database\Entities\StaffPeriod::findByPK($period->id)->status);
        self::assertStringNotContainsString('staff-kpi-close', $this->render(
            new PeriodPage(),
            [],
            ['period' => $period->id],
        ));

        $range = $this->render(new RangePage(), ['from' => self::lastWeek()[0], 'to' => self::lastWeek()[1]]);
        self::assertStringContainsString($admin->name, $range);
        self::assertStringContainsString('9', $range);
    }

    public function test_the_team_screen_explains_itself_until_a_norm_is_set_then_shows_who_keeps_up(): void
    {
        $this->boot(StaffKpiNav::LIST);
        $admin = $this->staff();
        $this->actAs($this->manager('admin', KpiPolicy::VIEW, KpiPolicy::MANAGE));
        $this->admin();
        $this->set('test.done', $admin, 2);

        $first = $this->render(new TeamPage());
        self::assertStringContainsString('data-staff-kpi-start', $first);
        self::assertStringContainsString('"template":"online"', $first, 'a starter norm opens the norm form filled in');

        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 5]]);
        $board = $this->render(new TeamPage());
        self::assertStringNotContainsString('data-staff-kpi-start', $board);
        self::assertStringContainsString('aria-valuenow="40"', $board);
        self::assertStringContainsString(Present::live(app(Live::class)->of($admin->id))[1], $board);
    }

    public function test_a_running_norm_is_on_pace_or_behind_by_the_share_of_the_period_passed(): void
    {
        $this->boot('/admin/players');
        $row = static fn(array $checks): array => ['met' => false, 'skip' => null, 'checks' => $checks];
        $atLeast = [
            'metric' => 'test.done',
            'op' => '>=',
            'value' => 10.0,
            'per' => null,
            'actual' => 4.0,
            'ok' => false,
        ];

        self::assertSame('pace', Present::live($row([$atLeast]), 0.4)[2]);
        self::assertSame('behind', Present::live($row([$atLeast]), 0.5)[2]);
        self::assertSame(
            'missed',
            Present::live($row([['op' => '<=', 'actual' => 12.0] + $atLeast]), 0.1)[2],
            'a broken ceiling does not heal',
        );
        self::assertSame('met', Present::live(['met' => true, 'skip' => null, 'checks' => []], 0.1)[2]);
        self::assertSame(
            'pace',
            Present::live($row([['actual' => 0.0] + $atLeast]), 0.0)[2],
            'nobody is behind before a day has ended',
        );
        self::assertSame(
            'behind',
            Present::live($row([['per' => 'test.all', 'actual' => 9.0] + $atLeast]), 0.1)[2],
            'a share does not grow with the days',
        );

        $monday = new \DateTimeImmutable('2026-11-16 23:00', Periods::zone());
        config()->set('staff_kpi.period', 'week');
        self::assertSame(0.0, Periods::elapsed($monday));
        self::assertEqualsWithDelta(3 / 7, Periods::elapsed($monday->modify('+3 days')), 0.001);
    }

    public function test_numbers_show_on_the_player_card_the_profile_and_the_staff_workplace_to_whom_they_may(): void
    {
        $this->boot('/admin/players');
        $admin = $this->staff();
        $colleague = $this->staff();
        $this->set('test.done', $admin, 2);
        $this->set('test.done', $colleague, 5);
        $this->norm([['metric' => 'test.done', 'op' => '>=', 'value' => 5]]);
        $player = Player::findByPK(player_for_user($admin)->id);
        $card = new ProfileCard();

        $this->actAs($admin);
        self::assertTrue($card->canView($admin), 'one\'s own numbers');
        $content = $card->getContent($admin);
        self::assertStringContainsString('aria-valuenow="40"', $content);
        $word = Present::live(app(Live::class)->of($admin->id))[1];
        self::assertContains($word, [(string) __('staff_kpi.pace.on'), (string) __('staff_kpi.pace.behind')]);
        self::assertStringContainsString($word, $content);
        self::assertFalse($card->canView($colleague), 'never a colleague\'s');
        config()->set('staff_kpi.own_visible', false);
        self::assertFalse($card->canView($admin), 'the site turned own numbers off');
        self::assertNull(( new KpiTab() )->getTab($player), 'the admin tab is for those who see everyone');

        $lead = $this->manager('admin', KpiPolicy::VIEW);
        $this->actAs($lead);
        $this->admin();
        self::assertTrue($card->canView($admin));
        self::assertFalse($card->canView($lead), 'not staff: no card');
        self::assertNotNull(( new KpiTab() )->getTab($player));
        self::assertStringContainsString($word, (string) ( new KpiTab() )->render($player));
        $section = ( new KpiPanel() )->provide($player, Actor::fromUser($lead));
        self::assertNotNull($section);
        self::assertSame($word, $section->rows[0]->chip);

        $list = ( new KpiList() )->page(new \Flute\Core\Moderation\Values\InboxQuery(Actor::fromUser($lead)));
        self::assertSame((string) $admin->id, $list->items[0]->id, 'not there yet before those who made it');
        self::assertSame(2, $list->total);
    }
}
