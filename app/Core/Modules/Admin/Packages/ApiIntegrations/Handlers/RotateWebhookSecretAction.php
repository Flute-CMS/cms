<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Packages\ApiKey\Support\SecretReveal;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Webhooks\WebhookService;

/**
 * Issues a new signing key for a JSON webhook and reveals it once. Per-record authorization is enforced upstream.
 */
final class RotateWebhookSecretAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $sub = $id > 0 ? WebhookSubscription::findByPK($id) : null;

        if ($sub === null || $sub->format !== WebhookService::JSON) {
            return ActionResult::make()->toast(__('admin-api-integrations.webhooks.messages.not_found'), 'error');
        }

        $secret = app(WebhookService::class)->rotateSecret($sub);

        IntegrationAudit::record('webhook.secret_rotated', 'webhook_subscription', $sub->id, [
            'url' => $sub->safeUrl(),
        ]);

        return SecretReveal::into(
            ActionResult::make(),
            __('admin-api-integrations.webhooks.reveal.title'),
            __('admin-api-integrations.webhooks.reveal.text', ['url' => $sub->safeUrl()]),
            $secret,
        )
            ->toast(__('admin-api-integrations.webhooks.messages.secret_rotated'), 'success')
            ->reload('webhooks-table')
            ->withDedicatedAudit();
    }
}
