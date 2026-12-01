<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;

/**
 * Power signal to a panel-linked server over the client API; clears the cached status so the card re-queries.
 */
abstract class AbstractPanelPowerAction
{
    abstract protected function signal(): string;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $server = ( $id = (int) $ctx->input('id') ) > 0 ? Server::findByPK($id) : null;

        if ($server === null || $server->panel_connection_id === null || (string) $server->panel_identifier === '') {
            return ActionResult::make()->toast(__('admin-server.panel.errors.not_linked'), 'error');
        }

        $connection = PanelConnection::findByPK($server->panel_connection_id);

        if ($connection === null || !$connection->enabled) {
            return ActionResult::make()->toast(__('admin-server.panel.errors.connection_missing'), 'error');
        }

        try {
            app(PanelProviderRegistry::class)
                ->for($connection)
                ->power($connection, (string) $server->panel_identifier, $this->signal());
        } catch (\RuntimeException $e) {
            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        cache()->delete('admin.server.status.' . $server->id);

        return ActionResult::make()->toast(__('admin-server.panel.power_sent', [
            '%signal%' => $this->signal(),
        ]), 'success');
    }
}
