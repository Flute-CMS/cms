<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Queries\PageListQuery;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;

/**
 * The live page a list row stands for, as a visitor sees it.
 */
final class OpenPageOnSiteAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $route = $this->route($ctx->input('id'));

        return $route === null
            ? ActionResult::make()->toast(__('admin-pages.messages.page_not_found'), 'error')
            : ActionResult::make()->redirect((string) url($route));
    }

    private function route(mixed $rowId): ?string
    {
        $siteId = PageListQuery::siteId($rowId);
        if ($siteId !== null) {
            $page = SectionPage::findByPK($siteId);
            if (!$page instanceof SectionPage || $page->published === null || ( $page->slug ?? '' ) === '') {
                return null;
            }

            return $page->slug === ReservedSlugRegistry::HOME ? '/' : '/' . $page->slug;
        }

        $id = (int) $rowId;
        $page = $id > 0 ? Page::findByPK($id) : null;

        return $page instanceof Page && $page->route !== '' ? $page->route : null;
    }
}
