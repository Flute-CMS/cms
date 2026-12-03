<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Throwable;

/** Toggle a single template's enabled state. Per-record authorization runs upstream in authorizeRecord. */
final class ToggleTemplateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $template = $id > 0 ? NotificationTemplate::findByPK($id) : null;

        if ($template === null) {
            return ActionResult::make()->toast(__('admin-notifications.errors.not_found'), 'error');
        }

        try {
            app(NotificationTemplateService::class)->toggle($template);
            ( new ContentAuditRecorder() )->notificationTemplate('admin.notification_template.toggled', $template);
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-notifications.messages.toggled'), 'success')
            ->reload('notification-templates-table')
            ->withDedicatedAudit();
    }
}
