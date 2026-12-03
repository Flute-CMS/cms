<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Queries\PageListQuery;
use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Admin\Packages\Pages\Support\SitePages;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Throwable;

/**
 * Bulk-delete the selected pages; a forbidden row is skipped, never fails the batch.
 */
final class BulkDeletePagesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $selected = $ctx->input('selected');
        $ids = SelectedIdNormalizer::normalize($selected);
        $siteIds = array_values(array_filter(array_map(
            PageListQuery::siteId(...),
            is_array($selected) ? $selected : [],
        )));
        if ($ids === [] && $siteIds === []) {
            return ActionResult::make()->toast(__('admin.bulk.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $service = app(AdminPagesService::class);
        $auditor = new ContentAuditRecorder();
        $done = 0;
        $skipped = 0;

        $sitePages = app(SitePages::class);
        $maySite = $ctx->can(EditTarget::PERMISSION);
        foreach (array_unique($siteIds) as $id) {
            $maySite && $sitePages->delete($id) ? $done++ : $skipped++;
        }

        foreach ($ids as $id) {
            $page = Page::findByPK($id);
            if ($page === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($page, 'pages.delete', 'admin.pages');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            try {
                $auditor->page('admin.page.deleted', $page);
                $service->deletePage($page);
                $done++;
            } catch (Throwable) {
                $skipped++;
            }
        }

        return ActionResult::make()
            ->toast(
                $skipped > 0
                    ? __('admin.bulk.deleted_skipped', ['done' => $done, 'skipped' => $skipped])
                    : __('admin.bulk.deleted', ['done' => $done]),
                $done > 0 ? 'success' : 'info',
            )
            ->reload('pages-table')
            ->withDedicatedAudit();
    }
}
