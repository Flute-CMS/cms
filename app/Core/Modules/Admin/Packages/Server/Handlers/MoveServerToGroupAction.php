<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\ServerGroup;
use Flute\Core\Servers\ServerGroups;

/**
 * Moves a dropped server out of `from` (`''` = ungrouped) into `group`; memberships in other groups stay.
 */
final class MoveServerToGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $server = Server::findByPK((int) $ctx->input('id'));
        $to = (int) $ctx->input('group');
        $from = (int) $ctx->input('from');
        $target = $to > 0 ? ServerGroup::findByPK($to) : null;

        if ($server === null || $to > 0 && $target === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $groups = app(ServerGroups::class);
        $ids = array_values(array_diff($groups->groupIdsFor($server->id), [$from]));
        if ($target !== null) {
            $ids[] = $target->id;
        }
        $groups->syncForServer($server->id, $ids);

        $message = $target !== null
            ? __('admin-server.groups.moved', ['group' => $target->name])
            : __('admin-server.groups.ungrouped_done', ['group' => ServerGroup::findByPK($from)->name ?? '']);

        return ActionResult::make()->toast($message, 'success')->reload('servers-table');
    }
}
