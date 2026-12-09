<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Support;

use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Webhooks\DiscordBody;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Core\Webhooks\WebhookService;

final class WebhookOptions
{
    /** Headings for the core's own event prefixes; a module's events fall under the module's title. */
    private const GROUPS = [
        'user' => 'players',
        'player' => 'players',
        'payment' => 'payments',
        'purchase' => 'payments',
        'moderation' => 'moderation',
        'comment' => 'moderation',
    ];

    /**
     * The events picker: plain labels, the event id as the muted second line (the receiver's code needs it),
     * grouped by section. Events the current admin may not receive are left out.
     *
     * @return array{options: array<string, string>, meta: array<string, array{description: string}>, groups: array<string, list<string>>}
     */
    public static function eventChoices(): array
    {
        $options = [WebhookEvents::ANY => __('admin-api-integrations.webhooks.events.all')];
        $meta = [];
        $groups = [(string) __('admin-api-integrations.webhooks.groups.everything') => [WebhookEvents::ANY]];

        foreach (WebhookEvents::all() as $event) {
            $permission = WebhookEvents::permission($event);

            if ($permission !== null && !user()->can($permission)) {
                continue;
            }

            $prefix = strstr($event, '.', true) ?: $event;
            $isCore = isset(self::GROUPS[$prefix]);
            $heading = $isCore
                ? (string) __('admin-api-integrations.webhooks.groups.' . self::GROUPS[$prefix])
                : self::moduleTitle($event) ?? ucfirst(str_replace('_', ' ', $prefix));
            $groups[$heading][] = $event;

            $options[$event] = $isCore
                ? WebhookEvents::label($event)
                : self::withoutSection(WebhookEvents::label($event));
            $meta[$event] = ['description' => $event];
        }

        return ['options' => $options, 'meta' => $meta, 'groups' => $groups];
    }

    /** A module label often opens with its section ("Chat: new message"); under the module's group heading that repeats it. */
    private static function withoutSection(string $label): string
    {
        $rest = preg_replace('/^[^:]{1,40}:\s+/u', '', $label) ?? $label;

        return $rest === '' ? $label : mb_strtoupper(mb_substr($rest, 0, 1)) . mb_substr($rest, 1);
    }

    /** The module an event comes from, guessed by its label's domain or its name: `flute.x.*` and `x.*` belong to module `x`. */
    private static function moduleTitle(string $event): ?string
    {
        $segments = explode('.', $event);
        $candidates = [
            (string) strtok((string) WebhookEvents::titleKey($event), '.'),
            $segments[0] === 'flute' ? $segments[1] ?? '' : $segments[0],
        ];
        $modules = app(ModuleManager::class);

        foreach ($candidates as $candidate) {
            $key = str_replace(['_', '-'], '', $candidate);
            $title = $key === '' ? $key : $modules->titleOf($key);

            if ($title !== $key) {
                return $title;
            }
        }

        return null;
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
        if ($format === WebhookService::DISCORD && !DiscordBody::accepts($url)) {
            return __('admin-api-integrations.webhooks.messages.discord_url');
        }

        $parts = parse_url($url);

        return $parts === false || ( $parts['scheme'] ?? '' ) !== 'https' || empty($parts['host'])
            ? __('admin-api-integrations.webhooks.messages.url_https')
            : null;
    }
}
