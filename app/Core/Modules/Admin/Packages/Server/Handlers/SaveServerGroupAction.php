<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerGroupSaver;
use Flute\Admin\Packages\Server\Surfaces\ServerGroupCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ServerGroup;

final class SaveServerGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $group = new ServerGroup();
        $errors = ( new ServerGroupSaver() )->save($group, $ctx->all());

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        return ActionResult::make()
            ->toast(__('admin-server.groups.messages.created'), 'success')
            ->closeSurface(ServerGroupCreateSurface::ID)
            ->reload('servers-table');
    }
}
