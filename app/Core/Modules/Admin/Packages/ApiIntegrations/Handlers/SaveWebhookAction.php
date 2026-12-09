<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Packages\ApiIntegrations\Support\WebhookOptions;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\WebhookCreateSurface;
use Flute\Admin\Packages\ApiKey\Support\SecretReveal;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Core\Webhooks\WebhookService;
use InvalidArgumentException;

/**
 * Registers a webhook: WebhookService enforces the public-https SSRF guard and encrypts the HMAC secret at rest; it is revealed once.
 */
final class SaveWebhookAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $url = trim((string) $ctx->input('url', ''));
        $events = WebhookEvents::sanitize((array) $ctx->input('events', []));

        $errors = [];
        $format = WebhookOptions::format($ctx->input('format'));

        if ($url === '') {
            $errors['url'] = __('validator.required');
        } elseif (( $refused = WebhookOptions::urlError($url, $format) ) !== null) {
            $errors['url'] = $refused;
        }
        if ($events === []) {
            $errors['events'] = __('admin-api-integrations.webhooks.messages.events_required');
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        try {
            $result = app(WebhookService::class)->register(user()->getCurrentUser(), $url, $events, $format);
        } catch (InvalidArgumentException) {
            return ActionResult::make()->validationErrors([
                'url' => __('admin-api-integrations.webhooks.messages.url_private'),
            ]);
        }

        $sub = $result['subscription'];

        IntegrationAudit::record('webhook.created', 'webhook_subscription', $sub->id, [
            'url' => $sub->safeUrl(),
            'events' => $sub->events,
            'format' => $sub->format,
        ]);

        $done = ActionResult::make();

        // Only a signed delivery has a secret worth showing.
        if ($sub->format === WebhookService::JSON) {
            SecretReveal::into(
                $done,
                __('admin-api-integrations.webhooks.reveal.title'),
                __('admin-api-integrations.webhooks.reveal.text', ['url' => $sub->safeUrl()]),
                $result['secret'],
            )->toast(__('admin-api-integrations.webhooks.messages.created'), 'success');
        } else {
            $done->toast(__('admin-api-integrations.webhooks.messages.created_unsigned'), 'success');
        }

        return $done->closeSurface(WebhookCreateSurface::ID)->reload('webhooks-table')->withDedicatedAudit();
    }
}
