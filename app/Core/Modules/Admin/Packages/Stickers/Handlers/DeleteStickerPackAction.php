<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerPacks;
use Flute\Core\Discussion\Stickers\TelegramStickerImport;

final class DeleteStickerPackAction
{
    public function __construct(
        private readonly StickerPacks $packs,
        private readonly TelegramStickerImport $import,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $pack = StickerPack::findByPK((int) $ctx->input('id'));
        if (!$pack instanceof StickerPack) {
            return ActionResult::make()->toast(__('admin-stickers.messages.pack_gone'), 'error');
        }
        // The import step does not check that its pack still exists: deleting it now would leave orphan stickers.
        $progress = $this->import->progress();
        if (
            $progress !== null
            && $progress['state'] === TelegramStickerImport::RUNNING
            && (int) $progress['pack'] === $pack->id
        ) {
            return ActionResult::make()->toast(__('admin-stickers.messages.importing'), 'error');
        }
        $this->packs->delete($pack);

        return ActionResult::make()
            ->toast(__('admin-stickers.messages.deleted', [':title' => $pack->title]), 'success')
            ->reload(StickerPacksPage::PACKS)
            ->reload(StickerPacksPage::HEADER);
    }
}
