<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Open the create drawer for a new page.
 */
final class CreatePageAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface('page-surface', [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?_surface=pages.form'),
        ]);
    }
}
