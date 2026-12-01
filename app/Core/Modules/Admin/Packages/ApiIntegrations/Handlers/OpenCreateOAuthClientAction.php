<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Surfaces\OAuthClientCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenCreateOAuthClientAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(OAuthClientCreateSurface::ID, [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?_surface=' . OAuthClientCreateSurface::ID),
        ]);
    }
}
