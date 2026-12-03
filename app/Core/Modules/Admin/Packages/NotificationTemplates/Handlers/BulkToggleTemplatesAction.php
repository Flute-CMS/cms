<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Throwable;

/** Bulk enable/disable the selected templates; a forbidden row is skipped, never fails the batch. */
final class BulkToggleTemplatesAction
{
    public function __construct(
        private readonly bool $enable,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = $ctx->input('selected', []);
        if (!is_array($ids) || $ids === []) {
            return ActionResult::make()->toast(__('admin-notifications.errors.not_found'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $service = app(NotificationTemplateService::class);
        $auditor = new ContentAuditRecorder();
        $count = 0;

        foreach ($ids as $raw) {
            $id = (int) $raw;
            if ($id <= 0) {
                continue;
            }

            $template = NotificationTemplate::findByPK($id);
            if ($template === null || $template->is_enabled === $this->enable) {
                continue;
            }

            try {
                $auth->authorizeRecord($template, 'notificationTemplate.update', 'admin.notifications');
            } catch (Throwable) {
                continue;
            }

            try {
                $service->toggle($template);
                $auditor->notificationTemplate('admin.notification_template.toggled', $template);
                $count++;
            } catch (Throwable $e) {
                logs()->error($e);
            }
        }

        $key = $this->enable
            ? 'admin-notifications.messages.bulk_enabled'
            : 'admin-notifications.messages.bulk_disabled';

        return ActionResult::make()
            ->toast(__($key, ['count' => $count]), $count > 0 ? 'success' : 'info')
            ->reload('notification-templates-table')
            ->withDedicatedAudit();
    }
}
