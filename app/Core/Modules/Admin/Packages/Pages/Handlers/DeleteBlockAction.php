<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PageBlock;

/**
 * Delete a legacy widget block from the page settings modal (`pages.form` -> `deleteBlock`).
 * The owning-page gate is enforced by the surface actions registry before this runs.
 */
final class DeleteBlockAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $blockId = (int) $ctx->input('block_id');
        $block = $blockId > 0 ? PageBlock::findByPK($blockId) : null;

        if ($block === null) {
            return ActionResult::make()->toast(__('admin-pages.messages.block_not_found'), 'error');
        }

        $pageId = $block->page->id;

        ( new ContentAuditRecorder() )->pageBlock('admin.page_block.deleted', $block);

        app(AdminPagesService::class)->deletePageBlock($block);

        return ActionResult::make()
            ->toast(__('admin-pages.messages.block_delete_success'), 'success')
            ->closeSurface('page-surface')
            ->reload('pages-table')
            ->openSurface('page-surface', [
                'type' => 'modal',
                'url' => '/admin/ui/surface?_surface=pages.form&id=' . $pageId,
            ])
            ->withDedicatedAudit();
    }
}
