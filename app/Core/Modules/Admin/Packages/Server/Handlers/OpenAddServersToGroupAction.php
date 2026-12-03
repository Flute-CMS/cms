<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Surfaces\ServerGroupAddSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenAddServersToGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = array_filter(
            array_map('intval', (array) $ctx->input('selected', [])),
            static fn(int $id): bool => $id > 0,
        );
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-server.messages.nothing_selected'), 'info');
        }

        return ActionResult::make()->openSurface(ServerGroupAddSurface::ID, [
            'type' => 'modal',
            'url' => (string) url(
                '/admin/ui/surface?_surface=' . ServerGroupAddSurface::ID . '&servers=' . implode(',', $ids),
            ),
        ]);
    }
}
