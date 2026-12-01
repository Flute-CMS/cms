<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Support\PackCard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerPacks;

final class MoveStickerAction
{
    public function __construct(
        private readonly StickerCatalog $catalog,
        private readonly StickerPacks $packs,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $sticker = Sticker::findByPK($id);
        if (!$sticker instanceof Sticker) {
            return ActionResult::make()->toast(__('admin-stickers.messages.sticker_gone'), 'error');
        }
        $siblings = $this->catalog->grouped([$sticker->packId])[$sticker->packId] ?? [];
        // move() finds the item by identity, so it has to be the very object from the list.
        foreach ($siblings as $sibling) {
            if ($sibling->id === $id) {
                $this->packs->move($siblings, $sibling, (int) $ctx->input('by') < 0 ? -1 : 1);

                break;
            }
        }

        return ActionResult::make()
            ->toast(__('admin-stickers.messages.moved'), 'success')
            ->reload(PackCard::gridId($sticker->packId));
    }
}
