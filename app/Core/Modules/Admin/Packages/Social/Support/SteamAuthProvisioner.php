<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Support;

use Flute\Core\Database\Entities\SocialNetwork;
use Throwable;

/**
 * Enables Sign in with Steam once a Steam Web API key is set; the provider reads app.steam_api, so its row keeps empty keys.
 * An existing Steam row is never changed: a disabled one stays disabled.
 */
final class SteamAuthProvisioner
{
    use ClearsSocialCache;

    /** @return bool true when a Steam provider was created */
    public function ensureFor(?string $apiKey): bool
    {
        if (trim((string) $apiKey) === '') {
            return false;
        }

        try {
            $exists = SocialNetwork::query()->where('key', 'Steam')->orWhere('key', 'HttpsSteam')->count() > 0;
            if ($exists) {
                return false;
            }

            $social = new SocialNetwork();
            $social->key = 'Steam';
            $social->icon = ( new SocialDriverCatalog() )->iconFor('Steam');
            $social->settings = ['keys' => []];
            $social->allowToRegister = true;
            $social->cooldownTime = 0;
            $social->enabled = true;
            $social->saveOrFail();
        } catch (Throwable $e) {
            // Saving the key must not fail because the provider couldn't be added; the admin can add it by hand.
            logs()->warning('Steam sign-in auto-provision failed: ' . $e->getMessage());

            return false;
        }

        $this->clearSocialCache();

        return true;
    }
}
