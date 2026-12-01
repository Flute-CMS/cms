<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Support\PackCard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Discussion\Stickers\StickerPacks;

final class DeleteStickerAction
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
        $this->packs->deleteSticker($sticker);

        return ActionResult::make()
            ->toast(__('admin-stickers.messages.sticker_deleted'), 'success')
            ->reload(PackCard::gridId($sticker->packId))
            ->reload(PackCard::metaId($sticker->packId));
    }
}
