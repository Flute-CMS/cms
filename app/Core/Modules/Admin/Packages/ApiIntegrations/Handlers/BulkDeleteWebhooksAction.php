<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\WebhookSubscription;
use Throwable;

/**
 * Bulk-delete the selected webhooks; each id is authorized per record, so one forbidden row never fails the batch.
 */
final class BulkDeleteWebhooksAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-api-integrations.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $done = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $sub = WebhookSubscription::findByPK($id);
            if ($sub === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($sub, 'webhooks.delete', 'admin.boss');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            IntegrationAudit::record('webhook.deleted', 'webhook_subscription', $sub->id, [
                'url' => $sub->safeUrl(),
            ]);

            $sub->delete();
            $done++;
        }

        return ActionResult::make()
            ->toast(
                sprintf('%s: %d (skipped %d)', __('admin-api-integrations.webhooks.messages.deleted'), $done, $skipped),
                $done > 0 ? 'success' : 'info',
            )
            ->reload('webhooks-table')
            ->withDedicatedAudit();
    }
}
