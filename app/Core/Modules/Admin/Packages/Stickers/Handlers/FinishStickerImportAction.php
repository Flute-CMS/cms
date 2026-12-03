<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Admin\Packages\Stickers\Support\ImportCard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Discussion\Stickers\TelegramStickerImport;

/**
 * Closes an import the progress line saw end: a finished one is forgotten with a toast, a failed one stays for the
 * import block to explain. Repeating it is harmless.
 */
final class FinishStickerImportAction
{
    public function __construct(
        private readonly TelegramStickerImport $import,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $progress = $this->import->progress();
        $result = ActionResult::make()->reload(ImportCard::ID);
        if ($progress === null || $progress['state'] === TelegramStickerImport::RUNNING) {
            return $result;
        }
        $result->reload(StickerPacksPage::PACKS)->reload(StickerPacksPage::HEADER);
        if ($progress['state'] !== TelegramStickerImport::DONE) {
            return $result;
        }
        $this->import->forget();

        $failed = (int) $progress['failed'];
        $taken = max(0, (int) $progress['total'] - $failed);
        $replace = [
            ':title' => (string) $progress['title'],
            ':stickers' => trans_choice('admin-stickers.pack.stickers', $taken),
            ':failed' => $failed,
        ];

        return $failed > 0
            ? $result->toast(__('admin-stickers.import.done_partly', $replace), 'warning')
            : $result->toast(__('admin-stickers.import.done', $replace), 'success');
    }
}
