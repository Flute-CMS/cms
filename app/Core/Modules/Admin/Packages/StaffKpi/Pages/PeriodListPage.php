<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Pages;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\Packages\StaffKpi\Surfaces\CreatePeriodSurface;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\StaffNorm;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Norms;
use Flute\Core\Moderation\Kpi\Notifications;
use Flute\Core\Moderation\Kpi\Periods;

/** Periods, drafts first by date: where reports are checked, closed and paid. */
final class PeriodListPage extends Page
{
    public const TABLE = 'staff-kpi-periods';

    private const T = 'staff_kpi.admin.list.';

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
        $manage = $ctx->can(KpiPolicy::MANAGE);
        $buttons = $manage
            ? [Component::make('button', 'staff-kpi-create')->props([
                'label' => self::T . 'create',
                'surface' => CreatePeriodSurface::ID,
                'variant' => 'primary',
            ])]
            : [];

        return Schema::make([
            Component::make('page-header', 'staff-kpi-list-header')
                ->props([
                    'title' => 'staff_kpi.admin.nav',
                    'description' => self::T . 'description',
                    'icon' => 'sl.linear.chart-square',
                    'docs' => 'users/staff-kpi',
                ])
                ->children($buttons),
            StaffKpiNav::tabs(),
            ...(
                $manage && array_filter(app(Norms::class)->all(), static fn(StaffNorm $n): bool => $n->isActive) === []
                    ? [Component::make('alert', 'staff-kpi-no-norms')
                        ->props([
                            'variant' => 'warning',
                            'title' => self::T . 'no_norms_title',
                            'text' => self::T . 'no_norms',
                        ])
                        ->children([Component::make('button', 'staff-kpi-no-norms-action')->props([
                            'label' => self::T . 'no_norms_action',
                            'variant' => 'secondary',
                            'href' => (string) url(StaffKpiNav::NORMS),
                        ])])]
                    : []
            ),
            Table::make(self::TABLE)
                ->columns([
                    Column::make('days', self::T . 'columns.days'),
                    Column::make('where', self::T . 'columns.where'),
                    Column::make('status', self::T . 'columns.status')->badge(),
                    Column::make('met', self::T . 'columns.met')->align('right'),
                    Column::make('rated', self::T . 'columns.rated')->align('right'),
                    Column::make('staff', self::T . 'columns.staff')->align('right'),
                    Column::make('rewards', self::T . 'columns.rewards')->align('right'),
                    Column::make('warns', self::T . 'columns.warns')->align('right'),
                ])
                ->rows(self::rows())
                ->footer(false)
                ->emptyText(self::T . 'empty')
                ->prop('emptyHint', self::T . 'empty_hint')
                ->prop(
                    'emptyAction',
                    $manage ? ['label' => self::T . 'create', 'surface' => CreatePeriodSurface::ID] : null,
                ),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private static function rows(): array
    {
        $periods = app(Periods::class)->list();
        if ($periods === []) {
            return [];
        }
        $totals = [];
        foreach (db()
            ->select([
                'period_id',
                new Fragment('COUNT(*) AS staff'),
                new Fragment('SUM(CASE WHEN norm_met = 1 THEN 1 ELSE 0 END) AS met'),
                new Fragment('SUM(CASE WHEN norm_met IS NOT NULL THEN 1 ELSE 0 END) AS rated'),
                new Fragment('SUM(COALESCE(reward, 0)) AS rewards'),
                new Fragment('SUM(CASE WHEN warn = 1 THEN 1 ELSE 0 END) AS warns'),
            ])
            ->from('staff_period_rows')
            ->where('period_id', 'IN', new Parameter(array_map(static fn(StaffPeriod $p): int => $p->id, $periods)))
            ->groupBy('period_id')
            ->fetchAll() as $row) {
            $totals[(int) $row['period_id']] = $row;
        }
        $servers = [];
        foreach (Server::findAll() as $server) {
            $servers[$server->id] = $server->name;
        }

        return array_map(static function (StaffPeriod $p) use ($totals, $servers): array {
            $t = $totals[$p->id] ?? ['staff' => 0, 'met' => 0, 'rated' => 0, 'rewards' => 0, 'warns' => 0];

            return [
                'id' => $p->id,
                '_href' => (string) url(StaffKpiNav::period($p->id)),
                'days' => Notifications::days($p->startsOn, $p->endsOn),
                'where' => $p->serverId > 0
                    ? $servers[$p->serverId] ?? '#' . $p->serverId
                    : (string) __(self::T . 'all_servers'),
                'status' => (string) __('staff_kpi.status.' . $p->status),
                'met' => (string) (int) $t['met'],
                'rated' => (string) (int) $t['rated'],
                'staff' => (string) (int) $t['staff'],
                'rewards' => format_balance((float) $t['rewards']),
                'warns' => (string) (int) $t['warns'],
            ];
        }, $periods);
    }
}
