<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerGroupSaver;
use Flute\Admin\Packages\Server\Surfaces\ServerGroupsSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\ServerGroup;
use Flute\Core\Servers\ServerGroups;

final class SaveServerGroupsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $server = Server::findByPK((int) $ctx->input('id'));
        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $ids = [];
        foreach ((array) $ctx->input('groups', []) as $id) {
            if (ServerGroup::findByPK((int) $id) !== null) {
                $ids[] = (int) $id;
            }
        }

        $name = trim((string) $ctx->input('new_group', ''));
        if ($name !== '') {
            $group = new ServerGroup();
            $errors = ( new ServerGroupSaver() )->save($group, ['name' => $name]);
            if ($errors !== []) {
                return ActionResult::make()->validationErrors(['new_group' => (string) reset($errors)]);
            }
            $ids[] = $group->id;
        }

        app(ServerGroups::class)->syncForServer($server->id, $ids);

        return ActionResult::make()
            ->toast(__('admin-server.groups.memberships_saved'), 'success')
            ->closeSurface(ServerGroupsSurface::ID)
            ->reload('servers-table');
    }
}
