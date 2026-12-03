<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\WebhookSubscription;

/**
 * Pause or resume a webhook; activating resets its failure counter. Per-record authorization is enforced upstream.
 */
final class ToggleWebhookAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $sub = $id > 0 ? WebhookSubscription::findByPK($id) : null;

        if ($sub === null) {
            return ActionResult::make()->toast(__('admin-api-integrations.webhooks.messages.not_found'), 'error');
        }

        $sub->active = !$sub->active;
        if ($sub->active) {
            $sub->failureCount = 0;
            $sub->lastError = null;
        }
        $sub->saveOrFail();

        IntegrationAudit::record('webhook.toggled', 'webhook_subscription', $sub->id, [
            'url' => $sub->safeUrl(),
            'active' => $sub->active,
        ]);

        $message = $sub->active
            ? __('admin-api-integrations.webhooks.messages.resumed')
            : __('admin-api-integrations.webhooks.messages.paused');

        return ActionResult::make()->toast($message, 'success')->reload('webhooks-table')->withDedicatedAudit();
    }
}
