<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Page;

/**
 * Delete a single page (and its blocks/permissions, via AdminPagesService).
 * Per-record authorization (IDOR gate) runs upstream in the descriptor's authorizeRecord guard.
 */
final class DeletePageAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $page = $id > 0 ? Page::findByPK($id) : null;

        if ($page === null) {
            return ActionResult::make()->toast(__('admin-pages.messages.page_not_found'), 'error');
        }

        ( new ContentAuditRecorder() )->page('admin.page.deleted', $page);

        app(AdminPagesService::class)->deletePage($page);

        return ActionResult::make()
            ->toast(__('admin-pages.messages.delete_success'), 'success')
            ->reload('pages-table')
            ->withDedicatedAudit();
    }
}
