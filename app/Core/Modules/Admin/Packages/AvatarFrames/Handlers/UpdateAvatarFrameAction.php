<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Handlers;

use Flute\Admin\Packages\AvatarFrames\Support\CosmeticItemWriter;
use Flute\Admin\Packages\AvatarFrames\Surfaces\AvatarFrameEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Enums\CosmeticKind;

/** Update a catalogue item; record authorization runs upstream on the surface descriptor. */
final class UpdateAvatarFrameAction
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

        $errors = CosmeticItemWriter::fill($item, $this->kind, $ctx);
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $item->saveOrFail();
        $this->kind->flushCache();

        return ActionResult::make()
            ->toast(__('admin-avatar-frames.messages.updated'), 'success')
            ->closeSurface(AvatarFrameEditSurface::idFor($this->kind))
            ->reload('avatar-frames-table');
    }
}
