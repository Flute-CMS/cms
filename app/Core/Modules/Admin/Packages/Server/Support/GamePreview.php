<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Core\Cache\AbstractCacheDriver;
use Throwable;

/**
 * Hover card: name and blurb ship with the page; only the Steam trailer is fetched lazily and cached for a week.
 */
final class GamePreview
{
    private const TTL = 7 * 86400;

    public static function about(string $mod): string
    {
        $key = 'admin-server.add.game.about.' . $mod;
        $text = __($key);

        return $text !== $key ? $text : '';
    }

    public static function trailer(string $mod): ?string
    {
        $appId = ServerGames::steamApp($mod);
        if ($appId === null) {
            return null;
        }

        $cacheKey = 'admin.server.game_trailer.' . $appId;
        /** @var AbstractCacheDriver $cache */
        $cache = cache();
        $cached = $cache->get($cacheKey); // @mago-expect analysis:mixed-assignment — narrowed just below
        if (is_array($cached) && array_key_exists('url', $cached)) {
            return is_string($cached['url']) ? $cached['url'] : null;
        }

        $url = null;
        try {
            $json = self::get('https://store.steampowered.com/api/appdetails?filters=movies&appids=' . $appId);
            $movie = (int) ( json_decode((string) $json, true)[$appId]['data']['movies'][0]['id'] ?? 0 );
            // Progressive 480p file: plays in a plain video tag, no player library needed.
            $candidate = 'https://cdn.akamai.steamstatic.com/steam/apps/' . $movie . '/movie480.mp4';
            if ($movie > 0 && self::exists($candidate)) {
                $url = $candidate;
            }
        } catch (Throwable $e) {
            logs()->debug('Game trailer lookup failed: ' . $e->getMessage());
        }
        $cache->set($cacheKey, ['url' => $url], $url !== null ? self::TTL : 3600);

        return $url;
    }

    private static function get(string $url): string|false
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3]);
        $body = curl_exec($ch);

        return is_string($body) && (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200 ? $body : false;
    }

    private static function exists(string $url): bool
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        curl_exec($ch);

        return (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
    }
}
