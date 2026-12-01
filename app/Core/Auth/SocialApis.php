<?php

declare(strict_types = 1);

namespace Flute\Core\Auth;

use Flute\Core\Integrations\ExternalApiRegistry;

/** Answers are the linked user's own, so nothing is cached. */
final class SocialApis
{
    public const YOUTUBE = 'youtube';
    public const TWITCH = 'twitch';

    public static function register(ExternalApiRegistry $registry): void
    {
        $registry->register(self::YOUTUBE, 'https://www.googleapis.com/youtube/v3/', static fn(): array => [], [
            // A project's default YouTube Data API quota is 10 000 units a day; a list read costs 1.
            'rate' => ['limit' => 10000, 'per' => 86400],
            'concurrency' => 4,
            'negative_ttl' => 60,
            'stale_ttl' => 0,
        ]);
        // Helix limits each user of the application on its own, so there is no shared budget to keep here.
        $registry->register(
            self::TWITCH,
            'https://api.twitch.tv/helix/',
            static function (): ?array {
                $id = app(SocialTokens::class)->clientId('Twitch');

                return $id === null ? null : ['headers' => ['Client-Id' => $id]];
            },
            [
                'concurrency' => 4,
                'negative_ttl' => 60,
                'stale_ttl' => 0,
            ],
        );
    }

    /** @return array{headers: array<string, string>} */
    public static function bearer(#[\SensitiveParameter] string $token): array
    {
        return ['headers' => ['Authorization' => 'Bearer ' . $token]];
    }
}
