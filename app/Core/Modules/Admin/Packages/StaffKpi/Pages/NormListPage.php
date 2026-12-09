<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Pages;

use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\Packages\StaffKpi\Surfaces\NormSurface;
use Flute\Admin\Packages\StaffKpi\Surfaces\RowSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Moderation\Kpi\Generators;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Norms;
use Flute\Core\Moderation\Kpi\Roster;

/** The reference of norms: group × server → conditions, bonus, warning. */
final class NormListPage extends Page
{
    public const TABLE = 'staff-kpi-norms-table';

    private const T = 'staff_kpi.admin.norms.';

    // Like its sibling tabs: the section's name, so the trail reads the same on every tab.
    public function title(): string
    {
        return 'staff_kpi.admin.nav';
    }

    public function permission(): string
    {
        return KpiPolicy::MANAGE;
    }

    public function schema(PageContext $ctx): Schema
    {
        $norms = app(Norms::class);
        $roster = app(Roster::class);
        $servers = [];
        foreach (Server::findAll() as $server) {
            $servers[$server->id] = $server->name;
        }
        $rows = [];
        foreach ($norms->all() as $norm) {
            $unknown = $norms->unknown($norm);
            $rows[] = [
                'id' => $norm->id,
                'group' => $norm->groupKey === ''
                    ? (string) __(self::T . 'any_group')
                    : $roster->groupLabel($norm->groupKey),
                'server' => $norm->serverId > 0
                    ? $servers[$norm->serverId] ?? '#' . $norm->serverId
                    : (string) __(self::T . 'all_servers'),
                'conditions' =>
                    implode(' · ', array_map(static fn(array $c): string => RowSurface::condition(
                        $c + ['per' => null],
                    ), $norm->conditions))
                        . (
                            $unknown === [] ? '' : ' · ' . __(self::T . 'unknown', ['keys' => implode(', ', $unknown)])
                        ),
                'reward' => $norm->reward === null ? '—' : format_balance((float) $norm->reward),
                'warn' => (string) __($norm->warnOnFail ? 'def.yes' : 'def.no'),
                'state' => (string) __(self::T . ( $norm->isActive ? 'on' : 'off' )),
            ];
        }
        $column = static fn(string $key): Column => Column::make($key, self::T . 'columns.' . $key);

        return Schema::make([
            Component::make('page-header', 'staff-kpi-norms-header')
                ->props([
                    'title' => 'staff_kpi.admin.nav',
                    'description' => self::T . 'description',
                    'icon' => 'sl.linear.chart-square',
                    'docs' => 'users/staff-kpi',
                    'ai' => Generators::SCREEN,
                ])
                ->children([
                    Component::make('button', 'staff-kpi-norm-create')->props([
                        'label' => self::T . 'add',
                        'variant' => 'primary',
                        'surface' => NormSurface::ID,
                    ]),
                ]),
            StaffKpiNav::tabs(),
            Table::make(self::TABLE)
                ->columns([
                    $column('group'),
                    $column('server'),
                    $column('conditions'),
                    $column('reward')->align('right'),
                    $column('warn'),
                    $column('state')->width('8rem'),
                ])
                ->rows($rows)
                ->total(count($rows))
                ->footer(false)
                ->emptyText(self::T . 'empty')
                ->prop('emptyHint', self::T . 'empty_hint')
                ->prop('emptyAction', ['label' => self::T . 'add', 'surface' => NormSurface::ID])
                ->rowSurface(NormSurface::ID)
                ->prop('rowSurfaceType', 'modal')
                ->rowActions([
                    RowAction::make('deleteNorm', 'def.delete')
                        ->color('danger')
                        ->confirmText((string) __(self::T . 'confirm_delete')),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('deleteNorm')
            ->authorize(KpiPolicy::MANAGE)
            ->handler(static function (PageContext $c): ActionResult {
                $norms = app(Norms::class);
                $norm = $norms->find((int) $c->input('id'));
                if ($norm !== null) {
                    // Closed periods keep their own copy of the norm.
                    $norms->delete($norm);
                    Live::forget();
                }

                return ActionResult::make()
                    ->toast((string) __(self::T . 'deleted'))
                    ->reload(self::TABLE);
            }));
    }
}
