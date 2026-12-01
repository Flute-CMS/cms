<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerGroupSaver;
use Flute\Admin\Packages\Server\Surfaces\ServerGroupEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ServerGroup;

final class UpdateServerGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $group = $id > 0 ? ServerGroup::findByPK($id) : null;

        if ($group === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $errors = ( new ServerGroupSaver() )->save($group, $ctx->all());

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        return ActionResult::make()
            ->toast(__('admin-server.groups.messages.updated'), 'success')
            ->closeSurface(ServerGroupEditSurface::ID)
            ->reload('servers-table');
    }
}
