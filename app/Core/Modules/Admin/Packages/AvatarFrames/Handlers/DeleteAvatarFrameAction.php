<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Enums\CosmeticKind;

/** Delete one item; record authorization runs upstream on the descriptor. */
final class DeleteAvatarFrameAction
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

        $item->delete();
        $this->kind->flushCache();

        return ActionResult::make()
            ->toast(__('admin-avatar-frames.messages.deleted'), 'success')
            ->reload('avatar-frames-header')
            ->reload('avatar-frames-table');
    }
}
