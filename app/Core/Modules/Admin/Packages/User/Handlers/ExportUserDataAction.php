<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\PrivacyService;

/**
 * GDPR export of the displayed user's data. Per-record authorization runs upstream (descriptor guard).
 */
final class ExportUserDataAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        app(PrivacyService::class)->requestExport($user);

        return ActionResult::make()
            ->toast(__('admin-users.messages.gdpr_export_queued'), 'success')
            ->withDedicatedAudit();
    }
}
