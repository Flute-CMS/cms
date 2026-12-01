<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationTemplateEditPage;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Throwable;

/** Reset a single template to its module defaults. Per-record authorization runs upstream (authorizeRecord). */
final class ResetTemplateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        // Editor page: id from the route; list row action: posted row id.
        $fromEditor = (int) $ctx->routeParam('id', 0) > 0;
        $id = $fromEditor ? (int) $ctx->routeParam('id') : (int) $ctx->input('id');
        $template = $id > 0 ? NotificationTemplate::findByPK($id) : null;

        if ($template === null) {
            return ActionResult::make()->toast(__('admin-notifications.errors.not_found'), 'error');
        }

        try {
            app(NotificationTemplateService::class)->reset($template);
            ( new ContentAuditRecorder() )->notificationTemplate('admin.notification_template.reset', $template);
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        $result = ActionResult::make()
            ->toast(__('admin-notifications.messages.reset'), 'success')
            ->withDedicatedAudit();

        return $fromEditor
            ? $result->location(NotificationTemplateEditPage::url((int) $template->id))
            : $result->reload('notification-templates-table');
    }
}
