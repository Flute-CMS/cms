<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Queue\Jobs\WebhookDeliveryJob;
use Flute\Core\Webhooks\WebhookService;
use RuntimeException;

/**
 * Sends one test event right now, past the queue, so the admin sees the receiver's answer at once.
 * The result counts like any delivery: a success clears the failure streak.
 */
final class TestWebhookAction
{
    public const EVENT = 'webhook.test';

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $sub = $id > 0 ? WebhookSubscription::findByPK($id) : null;

        if ($sub === null || !$sub->active) {
            return ActionResult::make()->toast(__('admin-api-integrations.webhooks.messages.not_found'), 'error');
        }

        try {
            ( new WebhookDeliveryJob(app(WebhookService::class)) )->handle([
                'subscription_id' => $sub->id,
                'event' => self::EVENT,
                'data' => ['url' => (string) config('app.url', '')],
                'delivery_id' => bin2hex(random_bytes(16)),
            ]);
        } catch (RuntimeException) {
            // @mago-expect lint:no-empty-catch-clause — the job records the failure on the subscription; it is read back below.
        }

        $sub = WebhookSubscription::findByPK($id);
        $status = $sub?->lastStatus;
        $ok = $sub !== null && $sub->lastError === null && $status !== null && $status < 300;

        return ActionResult::make()
            ->toast(
                $ok
                    ? __('admin-api-integrations.webhooks.messages.test_ok', [':status' => (string) $status])
                    : __('admin-api-integrations.webhooks.messages.test_failed', [
                        ':reason' => (string) $sub?->lastError,
                    ]),
                $ok ? 'success' : 'error',
            )
            ->reload('webhooks-table');
    }
}
