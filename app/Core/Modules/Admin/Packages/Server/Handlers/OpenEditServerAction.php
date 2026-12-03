<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;

/** IDOR guard: id is a navigation hint only — the server page re-resolves and re-authorizes. */
final class OpenEditServerAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        // Full page load on purpose: the #<tab> hash is applied on page load, not after a fragment swap.
        return ActionResult::make()->redirect(ServerViewPage::settingsUrl($server));
    }
}
