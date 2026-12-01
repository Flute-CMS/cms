<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Opens the create drawer for a new social network (lazy create form, no id).
 */
final class CreateSocialAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface('social-surface', [
            'type' => 'modal',
            'url' => '/admin/ui/surface?_surface=social.form',
        ]);
    }
}
