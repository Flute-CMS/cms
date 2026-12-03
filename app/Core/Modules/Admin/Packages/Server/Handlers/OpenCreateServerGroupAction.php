<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Surfaces\ServerGroupCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenCreateServerGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(ServerGroupCreateSurface::ID, [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?_surface=' . ServerGroupCreateSurface::ID),
        ]);
    }
}
