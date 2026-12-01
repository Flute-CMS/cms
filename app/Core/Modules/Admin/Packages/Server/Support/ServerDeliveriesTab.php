<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Pages\ServerDeliveriesPage;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\Contracts\ServerTabProvider;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Servers\Values\ServerTab;

/**
 * Deliveries tab on the server page; registered through the server-card seam.
 */
final class ServerDeliveriesTab implements ServerTabProvider
{
    /** A server without the plugin never had a queue — no tab for it. */
    public function getTab(Server $server): ?ServerTab
    {
        return app(ServerConnectTokenService::class)->hasToken($server)
            ? new ServerTab('deliveries', (string) __('admin-server.deliveries.tab'), 90)
            : null;
    }

    public function render(Server $server): mixed
    {
        $table = ServerDeliveriesPage::table(
            request()->query->all(),
            ServerDeliveriesPage::SERVER_TABLE,
            $server->id,
            user()->can('admin.servers'),
        );

        return view('admin-server::server-view.deliveries', [
            'table' => app(ComponentRenderer::class)->renderComponent($table),
            'all' => (string) url(route('admin.servers.deliveries', ['server' => $server->id])),
        ])->toHtml();
    }
}
