<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ServerGroup;
use Flute\Core\Servers\ServerGroups;

final class DeleteServerGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $group = $id > 0 ? ServerGroup::findByPK($id) : null;

        if ($group === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        // Members first: a stale pivot row would keep a server "in" a deleted group.
        app(ServerGroups::class)->sync($group->id, []);
        $group->delete();

        return ActionResult::make()
            ->toast(__('admin-server.groups.messages.deleted'), 'success')
            ->reload('servers-table');
    }
}
