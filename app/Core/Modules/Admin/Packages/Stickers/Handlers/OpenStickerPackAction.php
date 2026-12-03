<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Surfaces\StickerPackSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class OpenStickerPackAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(StickerPackSurface::ID, [
            'type' => 'modal',
            'url' => StickerPackSurface::url((int) $ctx->input('id')),
        ]);
    }
}
