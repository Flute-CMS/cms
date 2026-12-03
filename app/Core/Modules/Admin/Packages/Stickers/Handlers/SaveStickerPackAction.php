<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Admin\Packages\Stickers\Support\PackCard;
use Flute\Admin\Packages\Stickers\Surfaces\StickerPackSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerPacks;

final class SaveStickerPackAction
{
    public function __construct(
        private readonly StickerPacks $packs,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $title = trim((string) $ctx->input('title', ''));
        if ($title === '') {
            return ActionResult::make()->validationErrors(['title' => __('admin-stickers.errors.title')]);
        }
        $roles = array_map(intval(...), array_values(array_filter((array) $ctx->input('roles', []), is_numeric(...))));

        $id = (int) $ctx->input('id', 0);
        if ($id === 0) {
            $this->packs->create($title, $roles);

            return ActionResult::make()
                ->toast(__('admin-stickers.messages.created'), 'success')
                ->closeSurface(StickerPackSurface::ID)
                ->reload(StickerPacksPage::PACKS)
                ->reload(StickerPacksPage::HEADER);
        }

        $pack = StickerPack::findByPK($id);
        if (!$pack instanceof StickerPack) {
            return ActionResult::make()->toast(__('admin-stickers.messages.pack_gone'), 'error');
        }
        $this->packs->update($pack, $title, $roles, $pack->enabled);

        return ActionResult::make()
            ->toast(__('admin-stickers.messages.saved'), 'success')
            ->closeSurface(StickerPackSurface::ID)
            ->reload(PackCard::id($pack->id));
    }
}
