<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Exceptions\TooManyRequestsException;

/**
 * Console command over the panel API (no RCON). The panel returns no output: success means delivered.
 */
final class SendPanelCommandAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $server = ( $id = (int) $ctx->input('id') ) > 0 ? Server::findByPK($id) : null;
        $command = trim((string) $ctx->input('command'));

        if ($server === null || $server->panel_connection_id === null || (string) $server->panel_identifier === '') {
            return ActionResult::make()->toast(__('admin-server.panel.errors.not_linked'), 'error');
        }

        if ($command === '') {
            return ActionResult::make()->toast(__('admin-server.panel.errors.command_required'), 'error');
        }

        // The direct console route throttles; this surface path must not be the unthrottled twin.
        try {
            throttler()->throttle(['action' => 'panel_command', 'who' => user()->getCurrentUser()->id], 30, 60, 1);
        } catch (TooManyRequestsException) {
            return ActionResult::make()->toast(__('def.too_many_requests'), 'error');
        }

        $connection = PanelConnection::findByPK($server->panel_connection_id);

        if ($connection === null || !$connection->enabled) {
            return ActionResult::make()->toast(__('admin-server.panel.errors.connection_missing'), 'error');
        }

        try {
            app(PanelProviderRegistry::class)
                ->for($connection)
                ->sendCommand($connection, (string) $server->panel_identifier, $command);
        } catch (\RuntimeException $e) {
            ( new ServerAuditor() )->rconCommand($server, $command, false, $e->getMessage());

            return ActionResult::make()->toast($e->getMessage(), 'error')->withDedicatedAudit();
        }

        ( new ServerAuditor() )->rconCommand($server, $command, true);

        return ActionResult::make()->toast(__('admin-server.panel.command_sent'), 'success')->withDedicatedAudit();
    }
}
