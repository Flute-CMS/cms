<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Pages;

use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\Packages\StaffKpi\Support\RowsTable;
use Flute\Admin\Packages\StaffKpi\Surfaces\RowSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Kpi\Closing;
use Flute\Core\Moderation\Kpi\KpiDenied;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Notifications;
use Flute\Core\Moderation\Kpi\Periods;

/** A reporting period: every admin in one table, decisions by row, one "close and pay". */
final class PeriodPage extends Page
{
    public const BODY = 'staff-kpi-period';
    public const TABLE = 'staff-kpi-period-rows';

    private const T = 'staff_kpi.admin.period.';

    public function title(): string
    {
        return 'staff_kpi.admin.nav';
    }

    public function permission(): string
    {
        return KpiPolicy::VIEW;
    }

    public function schema(PageContext $ctx): Schema
    {
        $period = self::period($ctx);
        if ($period === null) {
            return Schema::make([Component::make('empty-state', 'staff-kpi-period-missing')
                ->props([
                    'title' => self::T . 'missing',
                    'icon' => 'sl.linear.chart-square',
                ])
                ->child(Component::make('link', 'staff-kpi-period-back')->props([
                    'label' => self::T . 'back',
                    'href' => (string) url(StaffKpiNav::PERIODS),
                    'icon' => 'sl.linear.arrow-left',
                    'variant' => 'secondary',
                ]))]);
        }
        $viewer = user()->getCurrentUser();
        $policy = app(KpiPolicy::class);
        $rows = array_map(RowsTable::fromStored(...), app(Periods::class)->rows($period));
        $editable = $policy->edit($viewer, $period);
        $state = TableState::fromQuery($ctx->all(), self::TABLE, [], RowsTable::FILTERS);
        $table = RowsTable::make(self::TABLE, $rows, $state, true);
        if ($editable) {
            $table
                ->rowSurface(RowSurface::ID)
                ->prop('rowSurfaceType', 'modal')
                ->selectable()
                ->bulkActions([
                    BulkAction::make('approveSelected', self::T . 'approve_selected')->icon('sl.linear.check-circle'),
                    BulkAction::make('skipSelected', self::T . 'skip_selected')->icon('sl.linear.close-circle'),
                ]);
        }

        $buttons = [];
        if ($editable) {
            $buttons[] = Component::make('button', 'staff-kpi-recompute')->props([
                'label' => self::T . 'recompute',
                'action' => 'recompute',
                'variant' => 'secondary',
                'icon' => 'sl.linear.restart',
            ]);
        }
        $blockers = [];
        if ($period->isDraft() && KpiPolicy::holds($viewer, KpiPolicy::PAYOUT)) {
            $blockers = app(Closing::class)->blockers($period, $viewer);
            $buttons[] = Component::make('button', 'staff-kpi-close')->props([
                'label' => self::T . 'close',
                'action' => 'closePeriod',
                'variant' => 'primary',
                'disabled' => $blockers !== [],
                'confirm' => (string) __(self::T . 'close_confirm'),
            ]);
        }

        return Schema::make([
            Component::make('stack', self::BODY)
                ->props(['gap' => 'md'])
                ->children([
                    Component::make('page-header', 'staff-kpi-period-header')
                        ->props([
                            'title' => self::heading($period),
                            'description' => self::periodStatus($period),
                            'back' => StaffKpiNav::PERIODS,
                        ])
                        ->children($buttons),
                    ...(
                        $blockers === []
                            ? []
                            : [Component::make('alert', 'staff-kpi-blockers')->props([
                                'variant' => 'warning',
                                'title' => self::T . 'blockers_title',
                                'text' => implode(' ', array_unique($blockers)),
                            ])]
                    ),
                    Component::make('fact-list', 'staff-kpi-period-facts')->props([
                        'columns' => 2,
                        'items' => self::facts($rows),
                    ]),
                    $table,
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $record = static fn(PageContext $c): ?StaffPeriod => self::period($c);

        return (new ActionRegistry())
            ->register(ActionDescriptor::make('recompute')
                ->authorize(KpiPolicy::MANAGE)
                ->authorizeRecord($record, 'edit', KpiPolicy::MANAGE)
                ->handler(static function (PageContext $c): ActionResult {
                    $period = self::period($c);
                    try {
                        app(Periods::class)->recompute(
                            $period ?? throw new KpiDenied('closed'),
                            user()->getCurrentUser()?->id,
                        );
                    } catch (KpiDenied $e) {
                        return ActionResult::make()->toast($e->getMessage(), 'error');
                    }

                    return ActionResult::make()
                        ->toast((string) __(self::T . 'recomputed'))
                        ->reload(self::BODY);
                }))
            ->register(ActionDescriptor::make('closePeriod')
                ->authorize(KpiPolicy::PAYOUT)
                ->authorizeRecord($record, 'close', KpiPolicy::PAYOUT)
                ->requiresElevation()
                ->handler(static function (PageContext $c): ActionResult {
                    try {
                        $event = app(Closing::class)->close(
                            self::period($c) ?? throw new KpiDenied('closed'),
                            user()->getCurrentUser() ?? throw new KpiDenied('close'),
                        );
                    } catch (KpiDenied $e) {
                        return ActionResult::make()->toast($e->errors['period'] ?? $e->getMessage(), 'error');
                    }

                    return ActionResult::make()
                        ->toast((string) __(self::T . 'closed', [
                            'sum' => format_balance($event->rewardsTotal),
                            'warns' => $event->warns,
                        ]))
                        ->reload(self::BODY);
                }))
            ->register(self::bulk('approveSelected', StaffPeriodRow::APPROVED))
            ->register(self::bulk('skipSelected', StaffPeriodRow::SKIPPED));
    }

    private static function bulk(string $name, string $decision): ActionDescriptor
    {
        return ActionDescriptor::make($name)
            ->authorize(KpiPolicy::MANAGE)
            ->handler(static function (PageContext $c) use ($decision): ActionResult {
                $by = user()->getCurrentUser();
                $policy = app(KpiPolicy::class);
                $done = 0;
                $skipped = 0;
                foreach ((array) $c->input('selected', []) as $id) {
                    $row = StaffPeriodRow::findByPK((int) $id);
                    if (!$row instanceof StaffPeriodRow || !$policy->decide($by, $row)) {
                        $skipped++;

                        continue;
                    }
                    try {
                        app(Periods::class)->decide($row, $decision, null, null, null, (int) $by?->id);
                    } catch (KpiDenied) {
                        $skipped++;

                        continue;
                    }
                    $done++;
                }

                return ActionResult::make()
                    ->toast((string) __(self::T . 'decided', ['done' => $done, 'skipped' => $skipped]))
                    ->reload(self::BODY);
            });
    }

    public static function period(PageContext $ctx): ?StaffPeriod
    {
        return app(Periods::class)->find((int) $ctx->routeParam('period'));
    }

    public static function heading(StaffPeriod $period): string
    {
        return (string) __(self::T . 'heading', [
            'days' => Notifications::days($period->startsOn, $period->endsOn),
            'where' => $period->serverId > 0
                ? \Flute\Core\Database\Entities\Server::findByPK($period->serverId)->name ?? '#' . $period->serverId
                : (string) __(self::T . 'all_servers'),
        ]);
    }

    private static function periodStatus(StaffPeriod $period): string
    {
        if ($period->isDraft()) {
            return (string) __(self::T . 'draft', ['at' => $period->computedAt?->format('d.m.Y H:i') ?? '—']);
        }
        $names = RowsTable::names([(int) $period->closedBy]);

        return (string) __(self::T . 'closed_by', [
            'at' => $period->closedAt?->format('d.m.Y H:i') ?? '—',
            'who' => $names[(int) $period->closedBy] ?? '—',
        ]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array{label: string, value: string}>
     */
    public static function facts(array $rows): array
    {
        $rated = array_filter($rows, static fn(array $r): bool => $r['met'] !== null);
        $met = array_filter($rows, static fn(array $r): bool => $r['met'] === true);
        $sum = array_sum(array_map(static fn(array $r): float => (float) ( $r['reward'] ?? 0 ), $rows));

        return [
            ['label' => self::T . 'facts.staff', 'value' => (string) count($rows)],
            [
                'label' => self::T . 'facts.met',
                'value' => $rated === []
                    ? (string) __(self::T . 'facts.no_norms')
                    : count($met) . ' / ' . count($rated),
            ],
            ['label' => self::T . 'facts.rewards', 'value' => format_balance($sum)],
            [
                'label' => self::T . 'facts.warns',
                'value' => (string) count(array_filter($rows, static fn(array $r): bool => (bool) $r['warn'])),
            ],
        ];
    }
}
