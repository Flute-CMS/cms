<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Enums\CosmeticKind;

/** Enable or disable an item; an equipped-but-now-inactive item stops resolving within the request. */
final class ToggleAvatarFrameAction
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $item = $this->kind->find((int) $ctx->input('id'));

        if ($item === null) {
            return ActionResult::make()->toast(__('admin-avatar-frames.messages.not_found'), 'error');
        }

        $item->active = !$item->active;
        $item->saveOrFail();
        $this->kind->flushCache();

        return ActionResult::make()
            ->toast(__('admin-avatar-frames.messages.updated'), 'success')
            ->reload('avatar-frames-table');
    }
}
