<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;

/** Server page: hide the server from the site (no queries, no listing) or bring it back. */
final class ToggleServerAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $server = Server::findByPK((int) $ctx->input('id'));
        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $server->enabled = !$server->enabled;
        $server->save();
        ( new ServerAuditor() )->toggled($server);

        return ActionResult::make()
            ->toast(__($server->enabled ? 'admin-server.page.enabled' : 'admin-server.page.disabled'), 'success')
            ->location((string) url('/admin/servers/' . $server->id))
            ->withDedicatedAudit();
    }
}
