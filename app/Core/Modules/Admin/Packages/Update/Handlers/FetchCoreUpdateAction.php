<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use RuntimeException;

/** Starts or stops the download of the engine release; the page's polling carries it on. */
final class FetchCoreUpdateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $core = new CoreUpdate();
        $row = $core->offered();
        if ($row === null) {
            return ActionResult::make()->toast(__('admin-update.no_updates'), 'error')->reload(UpdateCenterPage::PANEL);
        }

        if ((string) $ctx->input('cancel') === '1') {
            $core->feed()->cancel($row);

            return ActionResult::make()->reload(UpdateCenterPage::PANEL);
        }

        $need = (int) ceil($row['sidecar']['size'] / 1048576) * CoreUpdate::DISK_FACTOR;
        $free = @disk_free_space(\BASE_PATH);
        if ($free !== false && intdiv((int) $free, 1048576) < $need) {
            return ActionResult::make()->toast(__('admin-update.preflight.disk_space', [
                'need' => $need,
                'free' => intdiv((int) $free, 1048576),
            ]), 'error');
        }

        try {
            $core->feed()->start($row);
        } catch (RuntimeException) {
            return ActionResult::make()->toast(__('admin-update.preflight.dir_not_writable', [
                'path' => 'storage/app/update',
            ]), 'error');
        }

        return ActionResult::make()->reload(UpdateCenterPage::PANEL);
    }
}
