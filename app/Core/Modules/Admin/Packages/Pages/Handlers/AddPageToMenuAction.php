<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Navigation\Surfaces\NavigationFormSurface;
use Flute\Admin\Packages\Pages\Queries\PageListQuery;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SectionPage;

/**
 * Opens the new menu item form filled with a published page's address and title.
 */
final class AddPageToMenuAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = PageListQuery::siteId($ctx->input('id'));
        $page = $id !== null ? SectionPage::findByPK($id) : null;

        if (!$page instanceof SectionPage || $page->published === null || $page->slug === null) {
            return ActionResult::make()->toast(__('admin-pages.messages.page_not_found'), 'error');
        }

        $title = $page->published['meta']['title'] ?? null;

        return ActionResult::make()->openSurface(NavigationFormSurface::ID, [
            'type' => 'modal',
            'url' => (string) url(
                '/admin/ui/surface?'
                    . http_build_query([
                        '_surface' => NavigationFormSurface::ID,
                        'url' => '/' . $page->slug,
                        'title' => is_string($title) && trim($title) !== '' ? $title : $page->name,
                    ]),
            ),
        ]);
    }
}
