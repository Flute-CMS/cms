<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Queries\PageListQuery;
use Flute\Admin\Packages\Pages\Support\SitePages;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Studio\Content\EditTarget;

/**
 * Deletes a page of the site from the list; the home page stays.
 */
final class DeleteSitePageAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = PageListQuery::siteId($ctx->input('id'));
        $deleted = $id !== null && $ctx->can(EditTarget::PERMISSION) && app(SitePages::class)->delete($id);

        return $deleted
            ? ActionResult::make()
                ->toast(__('admin-pages.messages.delete_success'))
                ->reload('pages-table')
                ->withDedicatedAudit()
            : ActionResult::make()->toast(__('admin-pages.messages.delete_refused'), 'error')->reload('pages-table');
    }
}
