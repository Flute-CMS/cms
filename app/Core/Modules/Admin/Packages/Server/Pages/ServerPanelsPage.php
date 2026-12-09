<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Handlers\DeletePanelConnectionAction;
use Flute\Admin\Packages\Server\Handlers\TestPanelConnectionAction;
use Flute\Admin\Packages\Server\Support\PanelTypeCatalog;
use Flute\Admin\Packages\Server\Support\ServersArea;
use Flute\Admin\Packages\Server\Surfaces\PanelConnectionSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;

/**
 * Servers · Hosting panels (/admin/servers/panels): connected panels as rows; connecting one runs the import wizard.
 */
final class ServerPanelsPage extends Page
{
    public const LIST_ID = 'panel-connections';

    public function title(): ?string
    {
        return 'admin-server.panels.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $panels = PanelConnection::findAll();

        $counts = [];
        foreach (Server::query()->where('panel_connection_id', '>', 0)->fetchAll() as $server) {
            $counts[(int) $server->panel_connection_id] = ( $counts[(int) $server->panel_connection_id] ?? 0 ) + 1;
        }

        $rows = [];
        foreach ($panels as $panel) {
            $rows[] = [
                'id' => (int) $panel->id,
                'name' => $panel->name,
                'type' => PanelTypeCatalog::get($panel->type)->label ?? $panel->type,
                'logo' => PanelTypeCatalog::logoView($panel->type),
                'url' => $panel->isHostingToken() ? null : $panel->baseUrl(),
                'servers' => $counts[(int) $panel->id] ?? 0,
                'tone' => match (true) {
                    !$panel->enabled => 'muted',
                    $panel->isBroken() => 'danger',
                    $panel->last_status === 'ok' => 'success',
                    default => 'muted',
                },
                'state' => match (true) {
                    !$panel->enabled => __('admin-server.panels.state.off'),
                    $panel->isBroken() => __('admin-server.panels.state.broken', [
                        '%error%' => $panel->last_error ?: __('admin-server.panel.status_broken'),
                    ]),
                    $panel->last_status === 'ok' => __('admin-server.panels.state.ok'),
                    default => __('admin-server.panels.state.unchecked'),
                },
            ];
        }

        $header = Component::make('page-header', 'server-panels-header')->props([
            'title' => 'admin-server.panels.title',
            'description' => 'admin-server.panels.description',
            'icon' => 'sl.linear.server',
            'docs' => 'servers/panels',
        ]);
        if ($rows !== [] && $ctx->can('admin.servers')) {
            $header->children([Component::make('button', 'panel-connection-create')->props([
                'label' => 'admin-server.panel.add_connection',
                'icon' => 'sl.linear.add-circle',
                'variant' => 'primary',
                'href' => (string) url('/admin/servers/import'),
            ])]);
        }

        return Schema::make([
            $header,
            ServersArea::tabs(),
            Component::make('raw', self::LIST_ID)->props([
                'html' => (string) view('admin-server::panels.list', [
                    'rows' => $rows,
                    'canManage' => $ctx->can('admin.servers'),
                ])->toHtml(),
            ]),
            ...(
                $rows === [] && $ctx->can('admin.servers')
                    ? [Component::make('wizard-choices', 'panel-types')->props([
                        'title' => 'admin-server.panels.pick',
                        'choices' => PanelTypeCatalog::choices(),
                    ])]
                    : []
            ),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(ActionDescriptor::make('editPanelConnection')
            ->authorize('admin.servers')
            ->handler(static fn(PageContext $c): ActionResult => ActionResult::make()->openSurface(PanelConnectionSurface::ID, [
                'type' => 'modal',
                'record' => (int) $c->input('id'),
            ])));

        $registry->register(
            ActionDescriptor::make('deletePanelConnection')
                ->authorize('admin.servers')
                ->handler(DeletePanelConnectionAction::class),
        );

        $registry->register(
            ActionDescriptor::make('testPanelConnection')
                ->authorize('admin.servers')
                ->handler(TestPanelConnectionAction::class),
        );

        return $registry;
    }
}
