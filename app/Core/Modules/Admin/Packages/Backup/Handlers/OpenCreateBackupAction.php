<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Handlers;

use Flute\Admin\Packages\Backup\Surfaces\CreateBackupSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenCreateBackupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(CreateBackupSurface::ID, [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?_surface=' . CreateBackupSurface::ID),
        ]);
    }
}
