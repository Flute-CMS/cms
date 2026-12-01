<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Support;

use Flute\Core\Webhooks\DiscordBody;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Core\Webhooks\WebhookService;

final class WebhookOptions
{
    /** @return array<string, string> value => label; events the current admin may not receive are left out */
    public static function eventOptions(): array
    {
        $options = [
            WebhookEvents::ANY => __('admin-api-integrations.webhooks.events.all'),
        ];

        foreach (WebhookEvents::all() as $event) {
            $permission = WebhookEvents::permission($event);

            if ($permission !== null && !user()->can($permission)) {
                continue;
            }

            // The event name stays visible for the receiver's code.
            $options[$event] = WebhookEvents::label($event) . ' (' . $event . ')';
        }

        return $options;
    }

    /** @return array<string, string> value => label */
    public static function formatOptions(): array
    {
        $options = [];

        foreach (WebhookService::FORMATS as $format) {
            $options[$format] = __('admin-api-integrations.webhooks.formats.' . $format);
        }

        return $options;
    }

    public static function format(mixed $input): string
    {
        return in_array($input, WebhookService::FORMATS, true) ? $input : WebhookService::JSON;
    }

    /** The field error for an address the chosen format cannot deliver to, in the admin's language. */
    public static function urlError(string $url, string $format): ?string
    {
        return $format === WebhookService::DISCORD && !DiscordBody::accepts($url)
            ? __('admin-api-integrations.webhooks.messages.discord_url')
            : null;
    }
}
