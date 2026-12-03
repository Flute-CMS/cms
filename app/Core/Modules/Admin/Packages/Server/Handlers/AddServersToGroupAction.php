<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerGroupSaver;
use Flute\Admin\Packages\Server\Surfaces\ServerGroupAddSurface;
use Flute\Admin\Packages\Server\Surfaces\ServerGroupCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\ServerGroup;
use Flute\Core\Servers\ServerGroups;

final class AddServersToGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $auth = app(AdminAuthorization::class);
        $ids = [];
        foreach (ServerGroupCreateSurface::ids((string) $ctx->input('servers', '')) as $id) {
            $server = Server::findByPK($id);
            if ($server !== null && $auth->allowsRecord($server, 'servers.update', 'admin.servers')) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-server.messages.nothing_selected'), 'info');
        }

        $name = trim((string) $ctx->input('new_group', ''));
        if ($name !== '') {
            $group = new ServerGroup();
            $errors = ( new ServerGroupSaver() )->save($group, ['name' => $name]);
            if ($errors !== []) {
                return ActionResult::make()->validationErrors(['new_group' => (string) reset($errors)]);
            }
        } else {
            $group = ServerGroup::findByPK((int) $ctx->input('group'));
            if ($group === null) {
                return ActionResult::make()->validationErrors(['group' => __('admin-server.groups.add_pick')]);
            }
        }

        $groups = app(ServerGroups::class);
        $groups->sync($group->id, [...$groups->serverIdsIn($group->id), ...$ids]);

        return ActionResult::make()
            ->toast(__('admin-server.groups.added', ['group' => $group->name, 'count' => count($ids)]), 'success')
            ->closeSurface(ServerGroupAddSurface::ID)
            ->reload('servers-table');
    }
}
