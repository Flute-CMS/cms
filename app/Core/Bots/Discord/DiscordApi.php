<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Discord;

use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Resilience\OutboundHttp;
use GuzzleHttp\ClientInterface;
use Throwable;

/**
 * Thin client of the site's Discord bot: one `call()` that returns the decoded
 * answer or throws a {@see DiscordApiException}. The bot's keys live on the
 * Discord social network, next to the OAuth client they belong to.
 */
final class DiscordApi
{
    /** `SocialNetwork::$key` of Discord: the keys' home and the provider of linked accounts. */
    public const PROVIDER = 'Discord';

    public const BASE = 'https://discord.com/api/v10';

    /** @param array<string, mixed> $options extra Guzzle options (the social network's proxy) */
    public function __construct(
        private readonly string $token,
        private readonly ?ClientInterface $client = null,
        private readonly array $options = [],
    ) {
    }

    public static function configured(?ClientInterface $client = null): self
    {
        $settings = self::settings();

        return new self($settings['token'], $client, $settings['proxy']);
    }

    /**
     * `application_id` is the OAuth client id of the same Discord application.
     *
     * @return array{token: string, guild_id: string, application_id: string, public_key: string, proxy: array<string, string>}
     */
    public static function settings(): array
    {
        $social = SocialNetwork::findOne(['key' => self::PROVIDER]);
        $stored = $social?->getSettings() ?? [];
        $read = static fn(string $key): string => is_scalar($stored[$key] ?? null) ? trim((string) $stored[$key]) : '';

        return [
            'token' => $read('token'),
            'guild_id' => $read('guild_id'),
            'application_id' => $read('id'),
            'public_key' => strtolower($read('public_key')),
            'proxy' => $social?->getGuzzleProxyConfig() ?? [],
        ];
    }

    /**
     * @param ?array<int|string, mixed> $json request body; null sends none
     * @throws DiscordApiException
     */
    public function call(string $method, string $path, ?array $json = null): mixed
    {
        if ($this->token === '') {
            throw new DiscordApiException(DiscordApiException::TOKEN);
        }

        try {
            $response = ( $this->client ?? OutboundHttp::client('discord_bot', $this->options) )->request(
                $method,
                self::BASE . $path,
                [
                    'headers' => ['Authorization' => 'Bot ' . $this->token, 'Accept' => 'application/json'],
                    'http_errors' => false,
                ] + ( $json === null ? [] : ['json' => $json] ),
            );
        } catch (Throwable $e) {
            throw new DiscordApiException(DiscordApiException::NETWORK, str_replace(
                $this->token,
                '***',
                $e->getMessage(),
            ));
        }

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        if ($status >= 200 && $status < 300) {
            return $body;
        }

        $message = is_array($body) && is_string($body['message'] ?? null) ? $body['message'] : 'HTTP ' . $status;
        if (is_array($body) && isset($body['errors'])) {
            $message .= ' ' . mb_substr((string) json_encode($body['errors'], JSON_UNESCAPED_UNICODE), 0, 300);
        }

        throw new DiscordApiException(
            $status === 401 ? DiscordApiException::TOKEN : DiscordApiException::API,
            $message,
            $status,
            $status === 429 ? self::retryAfter($response->getHeaderLine('Retry-After'), $body) : null,
        );
    }

    private static function retryAfter(string $header, mixed $body): ?int
    {
        $seconds = is_numeric($header)
            ? (float) $header
            : ( is_array($body) && is_numeric($body['retry_after'] ?? null) ? (float) $body['retry_after'] : null );

        return $seconds === null ? null : max(1, (int) ceil($seconds));
    }
}
