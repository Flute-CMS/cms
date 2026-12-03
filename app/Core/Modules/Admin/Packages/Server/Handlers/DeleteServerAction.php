<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;

/**
 * Per-record authorization runs upstream via the descriptor's authorizeRecord guard; the server is re-resolved from the trusted id.
 */
final class DeleteServerAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        ( new ServerAuditor() )->deleted($server);

        $server->delete();

        return ActionResult::make()
            ->toast(__('admin-server.messages.server_deleted'), 'success')
            ->reload('servers-table')
            ->withDedicatedAudit();
    }
}
