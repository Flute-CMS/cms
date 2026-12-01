<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Support\ImportCard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Discussion\Exceptions\StickerImportFailed;
use Flute\Core\Discussion\Stickers\TelegramStickerImport;

final class StartStickerImportAction
{
    public function __construct(
        private readonly TelegramStickerImport $import,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        try {
            $this->import->start((string) $ctx->input(ImportCard::FIELD, ''));
        } catch (StickerImportFailed $e) {
            $field = in_array($e->getMessage(), ['bad_link', 'not_found'], true) ? ImportCard::FIELD : '_form';

            return ActionResult::make()->validationErrors([$field => ImportCard::error($e->getMessage())]);
        }

        return ActionResult::make()->reload(ImportCard::ID);
    }
}
