<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Support\ImportCard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Discussion\Stickers\TelegramStickerImport;

final class DismissStickerImportAction
{
    public function __construct(
        private readonly TelegramStickerImport $import,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $progress = $this->import->progress();
        if ($progress !== null && $progress['state'] !== TelegramStickerImport::RUNNING) {
            $this->import->forget();
        }

        return ActionResult::make()->reload(ImportCard::ID);
    }
}
