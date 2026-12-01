<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Surfaces\ServerGroupsSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenServerGroupsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(ServerGroupsSurface::ID, [
            'type' => 'modal',
            'url' => (string) url(
                '/admin/ui/surface?_surface=' . ServerGroupsSurface::ID . '&id=' . (int) $ctx->input('id'),
            ),
        ]);
    }
}
