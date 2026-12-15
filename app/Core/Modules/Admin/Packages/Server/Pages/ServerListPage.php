<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Handlers\BulkDeleteServersAction;
use Flute\Admin\Packages\Server\Handlers\BulkDisableServersAction;
use Flute\Admin\Packages\Server\Handlers\BulkEnableServersAction;
use Flute\Admin\Packages\Server\Handlers\DeleteServerAction;
use Flute\Admin\Packages\Server\Handlers\DeleteServerGroupAction;
use Flute\Admin\Packages\Server\Handlers\MoveServerToGroupAction;
use Flute\Admin\Packages\Server\Handlers\OpenAddServersToGroupAction;
use Flute\Admin\Packages\Server\Handlers\OpenCreateServerGroupAction;
use Flute\Admin\Packages\Server\Handlers\OpenEditServerGroupAction;
use Flute\Admin\Packages\Server\Handlers\OpenServerGroupsAction;
use Flute\Admin\Packages\Server\Handlers\ReorderServerGroupAction;
use Flute\Admin\Packages\Server\Queries\ServerListQuery;
use Flute\Admin\Packages\Server\Support\ServersArea;
use Flute\Admin\Packages\Server\Tables\ServerColumns;
use Flute\Admin\Packages\Server\Tables\ServerFilters;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\ServerGroup;

/**
 * Servers grouped under collapsible group rows; groups are created and renamed in modals, with no separate screen.
 */
final class ServerListPage extends Page
{
    public const TABLE = 'servers-table';

    public function title(): ?string
    {
        return 'admin-server.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), self::TABLE, ['identity'], ['status', 'mod'], 500);
        $rows = ( new ServerListQuery() )->all($state);
        $groups = ReorderServerGroupAction::ordered();
        $first = $groups[0]->id ?? null;
        $last = $groups !== [] ? $groups[count($groups) - 1]->id : null;

        $table = Table::make(self::TABLE)
            ->emptyView('admin-server::empty-onboarding')
            ->columns(ServerColumns::columns())
            ->filters(ServerFilters::filters())
            ->searchable(['name', 'ip', 'display_ip'])
            ->selectable()
            ->state($state)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->rowActions([
                RowAction::make('openServerGroups', __('admin-server.groups.move'))->icon(
                    'sl.linear.layers-minimalistic',
                ),
                RowAction::make('deleteServer', __('admin-server.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-server.confirms.delete_server')),
                RowAction::askAi('server'),
            ])
            ->bulkActions([
                BulkAction::make('openAddServersToGroup', __('admin-server.groups.add_bulk'))->icon(
                    'sl.linear.layers-minimalistic',
                ),
                BulkAction::make('bulkEnableServers', __('admin.bulk.enable_selected'))
                    ->icon('sl.linear.play')
                    ->color('success'),
                BulkAction::make('bulkDisableServers', __('admin.bulk.disable_selected'))
                    ->icon('sl.linear.power')
                    ->color('warning'),
                BulkAction::make('bulkDeleteServers', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ]);

        // Without any group the single «ungrouped» header would only add noise.
        if ($groups !== []) {
            $table
                ->groupBy('groups', $this->groupDefs($groups, $rows), 'admin-server.groups.ungrouped')
                ->groupDrop('moveServerToGroup')
                ->groupEmptyText('admin-server.groups.empty_group')
                ->groupActions([
                    RowAction::make('openEditServerGroup', 'admin-server.groups.edit_short')->inline(),
                    RowAction::make('reorderServerGroup', 'admin-server.groups.move_up')
                        ->icon('sl.linear.alt-arrow-up')
                        ->prop('params', ['dir' => 'up'])
                        ->visibleWhen(static fn(array $g): bool => (int) $g['key'] !== $first),
                    RowAction::make('reorderServerGroup', 'admin-server.groups.move_down')
                        ->icon('sl.linear.alt-arrow-down')
                        ->prop('params', ['dir' => 'down'])
                        ->visibleWhen(static fn(array $g): bool => (int) $g['key'] !== $last),
                    RowAction::make('deleteServerGroup', 'admin-server.groups.delete')
                        ->icon('sl.linear.trash-bin-trash')
                        ->color('danger')
                        ->confirmText(__('admin-server.groups.confirms.delete')),
                ]);
        }

        return Schema::make([
            Component::make('page-header', 'servers-header')
                ->props([
                    'title' => 'admin-server.title.list',
                    'description' => 'admin-server.title.description',
                    'icon' => 'sl.linear.server',
                    'docs' => 'start/servers',
                ])
                ->children(
                    $ctx->can('admin.servers')
                        ? [
                            Component::make('button', 'servers-new-group')->props([
                                'label' => 'admin-server.groups.new_group',
                                'icon' => 'sl.linear.layers-minimalistic',
                                'variant' => 'secondary',
                                'action' => 'openCreateServerGroup',
                            ]),
                            Component::make('button', 'servers-create')->props([
                                'label' => 'admin-server.buttons.add',
                                'icon' => 'sl.linear.add-circle',
                                'variant' => 'primary',
                                'href' => (string) url('/admin/servers/add'),
                            ]),
                        ] : [],
                ),
            ServersArea::tabs(),
            ...(
                $ctx->can('admin.servers') && $rows !== [] && OnboardingState::hintOpen('servers-panel-match')
                    ? [Component::make('raw', 'servers-panel-hint')->props([
                        'html' =>
                            '<div hx-get="'
                            . e((string) url('/admin/servers/panel-hint'))
                            . '" hx-trigger="load" hx-swap="outerHTML"></div>',
                    ])]
                    : []
            ),
            $table,
        ]);
    }

    /**
     * @param list<ServerGroup> $groups
     * @param list<array<string, mixed>> $rows
     * @return list<array{key: int, label: string, color: ?string, meta: string}>
     */
    private function groupDefs(array $groups, array $rows): array
    {
        $defs = [];
        foreach ($groups as $group) {
            $members = array_filter($rows, static fn(array $r): bool => in_array(
                (string) $group->id,
                $r['groups'],
                true,
            ));
            $online = array_filter($members, static fn(array $r): bool => $r['enabled'] && $r['online']);
            $defs[] = [
                'key' => $group->id,
                'label' => $group->name,
                'color' => $group->color ?: 'var(--fui-muted)',
                'meta' => $members === []
                    ? ''
                    : __('admin-server.groups.meta', [
                        'online' => count($online),
                        'count' => count($members),
                        'players' => array_sum(array_column($members, 'players_now')),
                    ]),
            ];
        }

        return $defs;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        $server = static fn(PageContext $c): ?object => Server::findByPK((int) $c->input('id'));
        $group = static fn(PageContext $c): ?object => ServerGroup::findByPK((int) $c->input('id'));

        $registry->register(
            ActionDescriptor::make('deleteServer')
                ->authorize('admin.servers')
                ->authorizeRecord($server, 'servers.delete', 'admin.servers')
                ->handler(DeleteServerAction::class),
        );

        $registry->register(
            ActionDescriptor::make('openServerGroups')
                ->authorize('admin.servers')
                ->authorizeRecord($server, 'servers.update', 'admin.servers')
                ->handler(OpenServerGroupsAction::class),
        );

        $registry->register(
            ActionDescriptor::make('moveServerToGroup')
                ->authorize('admin.servers')
                ->authorizeRecord($server, 'servers.update', 'admin.servers')
                ->handler(MoveServerToGroupAction::class),
        );

        $registry->register(
            ActionDescriptor::make('openCreateServerGroup')
                ->authorize('admin.servers')
                ->handler(OpenCreateServerGroupAction::class),
        );

        foreach ([
            'openEditServerGroup' => OpenEditServerGroupAction::class,
            'reorderServerGroup' => ReorderServerGroupAction::class,
        ] as $name => $handler) {
            $registry->register(
                ActionDescriptor::make($name)
                    ->authorize('admin.servers')
                    ->authorizeRecord($group, 'servers.update', 'admin.servers')
                    ->handler($handler),
            );
        }

        $registry->register(
            ActionDescriptor::make('deleteServerGroup')
                ->authorize('admin.servers')
                ->authorizeRecord($group, 'servers.delete', 'admin.servers')
                ->handler(DeleteServerGroupAction::class),
        );

        // Bulk actions authorize each id individually inside the handler.
        foreach ([
            'bulkEnableServers' => BulkEnableServersAction::class,
            'bulkDisableServers' => BulkDisableServersAction::class,
            'bulkDeleteServers' => BulkDeleteServersAction::class,
            'openAddServersToGroup' => OpenAddServersToGroupAction::class,
        ] as $name => $handler) {
            $registry->register(ActionDescriptor::make($name)->authorize('admin.servers')->handler($handler));
        }

        return $registry;
    }
}
