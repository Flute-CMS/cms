<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Discussion\Stickers\StickerPacks;

final class DescribeStickerAction
{
    public function __construct(
        private readonly StickerPacks $packs,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $sticker = Sticker::findByPK((int) $ctx->input('id'));
        if (!$sticker instanceof Sticker) {
            return ActionResult::make()->toast(__('admin-stickers.messages.sticker_gone'), 'error');
        }
        $this->packs->describe($sticker, (string) $ctx->input('emoji', ''));

        return ActionResult::make()->toast(__('admin-stickers.messages.described'), 'success');
    }
}
