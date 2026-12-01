<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Handlers;

use Flute\Admin\Packages\AvatarFrames\Surfaces\AvatarFrameEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Enums\CosmeticKind;

final class OpenEditAvatarFrameAction
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = AvatarFrameEditSurface::idFor($this->kind);

        return ActionResult::make()->openSurface($id, [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?_surface=' . $id . '&id=' . (int) $ctx->input('id')),
        ]);
    }
}
