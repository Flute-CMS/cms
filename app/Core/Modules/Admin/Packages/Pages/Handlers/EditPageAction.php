<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Page;

/**
 * Open the edit drawer for a page.
 */
final class EditPageAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $page = $id > 0 ? Page::findByPK($id) : null;

        if ($page === null) {
            return ActionResult::make()->toast(__('admin-pages.messages.page_not_found'), 'error');
        }

        return ActionResult::make()->openSurface('page-surface', [
            'type' => 'modal',
            'url' => '/admin/ui/surface?_surface=pages.form&id=' . $page->id,
        ]);
    }
}
