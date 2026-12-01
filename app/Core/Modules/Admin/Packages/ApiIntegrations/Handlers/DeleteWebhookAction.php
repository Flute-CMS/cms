<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\WebhookSubscription;

final class DeleteWebhookAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $sub = $id > 0 ? WebhookSubscription::findByPK($id) : null;

        if ($sub === null) {
            return ActionResult::make()->toast(__('admin-api-integrations.webhooks.messages.not_found'), 'error');
        }

        IntegrationAudit::record('webhook.deleted', 'webhook_subscription', $sub->id, [
            'url' => $sub->safeUrl(),
        ]);

        $sub->delete();

        return ActionResult::make()
            ->toast(__('admin-api-integrations.webhooks.messages.deleted'), 'success')
            ->reload('webhooks-table')
            ->withDedicatedAudit();
    }
}
