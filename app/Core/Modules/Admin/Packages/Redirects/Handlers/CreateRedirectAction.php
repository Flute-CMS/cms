<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Handlers;

use Flute\Admin\Packages\Redirects\Surfaces\RedirectFormSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class CreateRedirectAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(RedirectFormSurface::ID, [
            'type' => 'modal',
        ]);
    }
}
