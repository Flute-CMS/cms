<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenCreateApiKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(ApiKeyCreateSurface::ID, [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?_surface=' . ApiKeyCreateSurface::ID),
        ]);
    }
}
