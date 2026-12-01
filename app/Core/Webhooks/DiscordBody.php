<?php

declare(strict_types = 1);

namespace Flute\Core\Webhooks;

use Throwable;

/**
 * Turns an event into the body a Discord webhook accepts. An event without a
 * presenter (or with a failing one) goes out as its title and a link.
 */
final class DiscordBody
{
    public const HOSTS = ['discord.com', 'discordapp.com', 'ptb.discord.com', 'canary.discord.com'];

    private const COLORS = [
        WebhookCard::INFO => 0x1570EF,
        WebhookCard::SUCCESS => 0x17B26A,
        WebhookCard::DANGER => 0xF04438,
    ];

    public static function accepts(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return (
            in_array($host, self::HOSTS, true)
            && str_starts_with((string) parse_url($url, PHP_URL_PATH), '/api/webhooks/')
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{embeds: list<array<string, mixed>>, allowed_mentions: array{parse: list<string>}}
     */
    public static function build(string $event, array $payload, string $locale, ?int $now = null): array
    {
        $card = self::card($event, $payload, $locale);

        $embed = [
            'title' => mb_substr($card->title, 0, 256),
            'color' => self::COLORS[$card->tone] ?? self::COLORS[WebhookCard::INFO],
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $now ?? time()),
        ];

        if ($card->text !== '') {
            $embed['description'] = mb_substr($card->text, 0, 4096);
        }

        if ($card->url !== null && preg_match('#^https?://#i', $card->url) === 1) {
            $embed['url'] = $card->url;
        }

        foreach (array_slice($card->fields, 0, 25, true) as $name => $value) {
            if ((string) $name === '' || (string) $value === '') {
                continue;
            }

            $embed['fields'][] = [
                'name' => mb_substr((string) $name, 0, 256),
                'value' => mb_substr((string) $value, 0, 1024),
                'inline' => true,
            ];
        }

        // Nothing in a card may ping @everyone or a role.
        return ['embeds' => [$embed], 'allowed_mentions' => ['parse' => []]];
    }

    /** @param array<string, mixed> $payload */
    private static function card(string $event, array $payload, string $locale): WebhookCard
    {
        $present = WebhookEvents::presenter($event);

        if ($present !== null) {
            try {
                $card = $present($payload, $locale);

                if ($card instanceof WebhookCard) {
                    return $card;
                }
            } catch (Throwable $e) {
                logs()->warning("webhook.present_failed[{$event}]: " . $e->getMessage());
            }
        }

        $url = $payload['url'] ?? null;

        return new WebhookCard(
            WebhookEvents::label($event),
            url: is_string($url) ? $url : (string) config('app.url', ''),
        );
    }
}
