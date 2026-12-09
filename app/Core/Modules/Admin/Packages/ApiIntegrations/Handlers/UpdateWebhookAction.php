<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Packages\ApiIntegrations\Support\WebhookOptions;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\WebhookEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Core\Webhooks\WebhookService;
use InvalidArgumentException;

/**
 * Updates a webhook's endpoint, events and active flag; the URL is re-validated against the SSRF guard, the secret is untouched.
 */
final class UpdateWebhookAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $sub = $id > 0 ? WebhookSubscription::findByPK($id) : null;

        if ($sub === null) {
            return ActionResult::make()->toast(__('admin-api-integrations.webhooks.messages.not_found'), 'error');
        }

        $url = trim((string) $ctx->input('url', ''));
        $events = WebhookEvents::sanitize((array) $ctx->input('events', []));

        $format = WebhookOptions::format($ctx->input('format', $sub->format));
        $errors = [];
        if ($url === '') {
            $errors['url'] = __('validator.required');
        } elseif (( $refused = WebhookOptions::urlError($url, $format) ) !== null) {
            $errors['url'] = $refused;
        }
        if ($events === []) {
            $errors['events'] = __('admin-api-integrations.webhooks.messages.events_required');
        }

        if ($errors === []) {
            try {
                app(WebhookService::class)->assertDeliverable($url, $format);
            } catch (InvalidArgumentException) {
                $errors['url'] = __('admin-api-integrations.webhooks.messages.url_private');
            }
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $sub->url = $url;
        $sub->format = $format;
        $sub->events = $events;
        $sub->active = (bool) $ctx->input('active', false);
        $sub->saveOrFail();

        IntegrationAudit::record('webhook.updated', 'webhook_subscription', $sub->id, [
            'url' => $sub->safeUrl(),
            'events' => $sub->events,
            'format' => $sub->format,
            'active' => $sub->active,
        ]);

        return ActionResult::make()
            ->toast(__('admin-api-integrations.webhooks.messages.updated'), 'success')
            ->closeSurface(WebhookEditSurface::ID)
            ->reload('webhooks-table')
            ->withDedicatedAudit();
    }
}
