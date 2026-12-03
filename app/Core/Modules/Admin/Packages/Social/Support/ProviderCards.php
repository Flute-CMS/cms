<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Support;

use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Read model for the Login providers card grid: the featured providers first
 * (connected or not), then every other provider already registered.
 *
 * States: `connected` (on and has what it needs), `off` (set up, switched off),
 * `needs_key` (a row exists but its credentials are empty), `ready` (Steam only:
 * the Steam Web API key is already in Settings, one click turns login on),
 * `none` (not set up).
 */
final class ProviderCards
{
    /**
     * @return list<array{key: string, label: string, icon: string, state: string, id: ?int, console: ?string}>
     */
    public static function rows(SocialDriverCatalog $catalog): array
    {
        $byKey = [];
        foreach (SocialNetwork::findAll() as $social) {
            $key = $social->key === 'HttpsSteam' ? 'Steam' : $social->key;
            $byKey[$key] = $social;
        }

        $featured = array_keys($catalog->featured);
        // A row saved under an older key (TwitchTV) is its network's card: no second, empty one beside it.
        foreach (array_keys($byKey) as $stored) {
            $network = SocialAccounts::canonical($stored);
            if ($network !== $stored) {
                $featured = array_diff($featured, [$network]);
            }
        }
        $keys = array_values(array_unique(array_merge($featured, array_keys($byKey))));

        $rows = [];
        foreach ($keys as $key) {
            $social = $byKey[$key] ?? null;

            $rows[] = [
                'key' => $key,
                'label' => $catalog->labelFor($key),
                'icon' => $social !== null && $social->icon !== '' ? $social->icon : $catalog->iconFor($key),
                'state' => self::state($key, $social, $catalog),
                'id' => $social?->id,
                'console' => $catalog->consoleFor(SocialAccounts::canonical($key)),
            ];
        }

        return $rows;
    }

    private static function state(string $key, ?SocialNetwork $social, SocialDriverCatalog $catalog): string
    {
        $steamKey = trim((string) config('app.steam_api', ''));

        if ($social === null) {
            return $key === 'Steam' && $steamKey !== '' ? 'ready' : 'none';
        }

        $hasCredentials = $key === 'Steam'
            ? $steamKey !== ''
            : trim((string) ( $social->getSettings()['id'] ?? '' )) !== '' || $catalog->borrowsGoogleKeys($key);

        if (!$hasCredentials) {
            return 'needs_key';
        }

        return $social->enabled ? 'connected' : 'off';
    }
}
