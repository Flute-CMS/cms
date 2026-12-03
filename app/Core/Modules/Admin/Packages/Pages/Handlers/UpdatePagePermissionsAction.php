<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Support\PageWriter;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Page;

/**
 * Sync a page's permission set from the permissions tab (`pages.form` -> `updatePermissions`).
 * Escalation guard ({@see PageWriter::syncPermissions}) stops actors granting permissions they do not hold.
 */
final class UpdatePagePermissionsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $page = $id > 0 ? Page::findByPK($id) : null;

        if (!$page instanceof Page) {
            return ActionResult::make()->toast(__('admin-pages.messages.page_not_found'), 'error');
        }

        ( new PageWriter() )->applyAccess(
            $page,
            $ctx->input('visibleOnlyForLoggedIn', false),
            $ctx->input('visibleOnlyForGuests', false),
            $ctx->input('permissions', []),
        );

        ( new ContentAuditRecorder() )->page('admin.page.permissions_updated', $page);

        return ActionResult::make()
            ->toast(__('admin-pages.messages.page_updated'), 'success')
            ->reload('pages-table')
            ->withDedicatedAudit();
    }
}
