<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Handlers;

use Flute\Admin\Packages\Redirects\Support\ClearsRedirectCache;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Redirect;
use Throwable;

/**
 * Each id is authorized per record and skipped on deny, so one forbidden row never fails the batch.
 */
final class BulkDeleteRedirectsAction
{
    use ClearsRedirectCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin.bulk.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $auditor = new ContentAuditRecorder();
        $done = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $redirect = Redirect::findByPK($id);
            if ($redirect === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($redirect, 'redirects.delete', 'admin.redirects');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            $auditor->redirect('admin.redirect.deleted', $redirect);
            $redirect->removeConditions();
            $redirect->delete();
            $done++;
        }

        if ($done > 0) {
            $this->clearRedirectCache();
        }

        $message = $skipped > 0
            ? __('admin.bulk.deleted_skipped', ['done' => $done, 'skipped' => $skipped])
            : __('admin.bulk.deleted', ['done' => $done]);

        return ActionResult::make()
            ->toast($message, $done > 0 ? 'success' : 'info')
            ->reload('redirects-table')
            // Counters live in their own fragment; reload it or they show pre-mutation numbers.
            ->reload('redirects-tabs')
            ->withDedicatedAudit();
    }
}
