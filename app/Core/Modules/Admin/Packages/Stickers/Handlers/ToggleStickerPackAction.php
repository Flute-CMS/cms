<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Support\PackCard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerPacks;

final class ToggleStickerPackAction
{
    public function __construct(
        private readonly StickerPacks $packs,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $pack = StickerPack::findByPK((int) $ctx->input('id'));
        if (!$pack instanceof StickerPack) {
            return ActionResult::make()->toast(__('admin-stickers.messages.pack_gone'), 'error');
        }
        $this->packs->update(
            $pack,
            $pack->title,
            array_map(intval(...), (array) ( $pack->roles ?? [] )),
            !$pack->enabled,
        );

        return ActionResult::make()
            ->toast(__('admin-stickers.messages.' . ( $pack->enabled ? 'enabled' : 'disabled' )), 'success')
            ->reload(PackCard::metaId($pack->id));
    }
}
