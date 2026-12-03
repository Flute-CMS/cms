<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Handlers;

use Flute\Admin\Packages\Redirects\Support\ClearsRedirectCache;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Redirect;

/**
 * Per-record authorization (IDOR) is enforced upstream by the descriptor's authorizeRecord guard.
 */
final class DeleteRedirectAction
{
    use ClearsRedirectCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $redirect = $id > 0 ? Redirect::findByPK($id) : null;

        if ($redirect === null) {
            return ActionResult::make()->toast(__('admin-redirects.messages.not_found'), 'error');
        }

        ( new ContentAuditRecorder() )->redirect('admin.redirect.deleted', $redirect);

        $redirect->removeConditions();
        $redirect->delete();

        $this->clearRedirectCache();

        return ActionResult::make()
            ->toast(__('admin-redirects.messages.delete_success'), 'success')
            ->reload('redirects-table')
            // Counters live in their own fragment; reload it or they show pre-mutation numbers.
            ->reload('redirects-tabs')
            ->withDedicatedAudit();
    }
}
