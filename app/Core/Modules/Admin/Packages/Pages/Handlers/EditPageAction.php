<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Pages\PageListPage;
use Flute\Admin\Packages\Pages\Queries\PageListQuery;
use Flute\Admin\Packages\Pages\Support\SitePages;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;

/**
 * Open a page for editing: a title-and-SEO record in its settings window, a page of the site in Studio.
 */
final class EditPageAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $siteId = PageListQuery::siteId($ctx->input('id'));
        if ($siteId !== null) {
            return $this->studio($siteId);
        }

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

    private function studio(int $id): ActionResult
    {
        $page = SectionPage::findByPK($id);
        $slug = $page instanceof SectionPage ? SitePages::address($page) : '';
        if ($slug === '') {
            return ActionResult::make()->toast(__('admin-pages.messages.page_not_found'), 'error');
        }

        return ActionResult::make()->redirect(PageListPage::studioUrl(
            $slug === ReservedSlugRegistry::HOME ? '/' : '/' . $slug,
        ));
    }
}
