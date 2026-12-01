<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Throwable;

/** Bulk-delete the selected templates; a forbidden row is skipped, never fails the batch. */
final class BulkDeleteTemplatesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-notifications.errors.not_found'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $service = app(NotificationTemplateService::class);
        $auditor = new ContentAuditRecorder();
        $count = 0;

        foreach ($ids as $id) {
            $template = NotificationTemplate::findByPK($id);
            if ($template === null) {
                continue;
            }

            try {
                $auth->authorizeRecord($template, 'notificationTemplate.delete', 'admin.notifications');
            } catch (Throwable) {
                continue;
            }

            try {
                $auditor->notificationTemplate('admin.notification_template.deleted', $template);
                $service->delete($template);
                $count++;
            } catch (Throwable $e) {
                logs()->error($e);
            }
        }

        return ActionResult::make()
            ->toast(
                __('admin-notifications.messages.bulk_deleted', ['count' => $count]),
                $count > 0 ? 'success' : 'info',
            )
            ->reload('notification-templates-table')
            ->withDedicatedAudit();
    }
}
