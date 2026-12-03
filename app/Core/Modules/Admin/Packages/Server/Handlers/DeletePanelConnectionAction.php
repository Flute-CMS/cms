<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;

final class DeletePanelConnectionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $connection = $id > 0 ? PanelConnection::findByPK($id) : null;

        if ($connection === null) {
            return ActionResult::make()->toast(__('admin-server.panel.errors.connection_missing'), 'error');
        }

        foreach (Server::query()->where('panel_connection_id', $connection->id)->fetchAll() as $server) {
            $server->panel_connection_id = null;
            $server->panel_identifier = null;
            $server->save();
            cache()->delete('admin.server.status.' . $server->id);
        }

        $connection->delete();

        return ActionResult::make()->toast(__('admin-server.panel.deleted'), 'success')->reload('panel-connections');
    }
}
