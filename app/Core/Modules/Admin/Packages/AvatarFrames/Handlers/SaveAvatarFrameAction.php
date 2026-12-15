<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Handlers;

use Flute\Admin\Packages\AvatarFrames\Support\CosmeticItemWriter;
use Flute\Admin\Packages\AvatarFrames\Surfaces\AvatarFrameCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Enums\CosmeticKind;

/** Create a catalogue item of one kind, then flush that kind's resolver cache. */
final class SaveAvatarFrameAction
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $class = $this->kind->entity();
        $item = new $class();

        $errors = CosmeticItemWriter::fill($item, $this->kind, $ctx);
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $item->saveOrFail();
        $this->kind->flushCache();

        return ActionResult::make()
            ->toast(__('admin-avatar-frames.messages.created'), 'success')
            ->closeSurface(AvatarFrameCreateSurface::idFor($this->kind))
            ->reload('avatar-frames-header')
            ->reload('avatar-frames-table');
    }
}
