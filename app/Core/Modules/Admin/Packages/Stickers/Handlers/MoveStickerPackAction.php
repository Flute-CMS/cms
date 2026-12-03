<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerPacks;

final class MoveStickerPackAction
{
    public function __construct(
        private readonly StickerCatalog $catalog,
        private readonly StickerPacks $packs,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $siblings = $this->catalog->packs();
        // move() finds the item by identity, so it has to be the very object from the list.
        $pack = $this->catalog->pack((int) $ctx->input('id'));
        if (!$pack instanceof StickerPack) {
            return ActionResult::make()->toast(__('admin-stickers.messages.pack_gone'), 'error');
        }
        $this->packs->move($siblings, $pack, (int) $ctx->input('by') < 0 ? -1 : 1);

        return ActionResult::make()
            ->toast(__('admin-stickers.messages.moved'), 'success')
            ->reload(StickerPacksPage::PACKS);
    }
}
