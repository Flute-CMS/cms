<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Admin\Packages\Modules\Surfaces\ModuleUploadSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Opens the upload modal. Not record-scoped: the page-level admin.boss permission applies.
 */
final class OpenUploadModuleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(ModuleUploadSurface::ID, [
            'type' => 'modal',
            'width' => 'md',
            'url' => (string) url('/admin/ui/surface?_surface=' . ModuleUploadSurface::ID),
        ]);
    }
}
