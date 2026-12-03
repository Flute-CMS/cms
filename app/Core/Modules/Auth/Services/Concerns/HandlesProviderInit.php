<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Flute\Core\Auth\SocialTokens;
use Flute\Core\Modules\Auth\Hybrid\Storage\StorageSession;
use Hybridauth\Hybridauth;

trait HandlesProviderInit
{
    private function overrideDefaultProviders(): void
    {
        $this->replaceDiscordProvider();
        $this->initializePSR();
    }

    private function initializePSR(): void
    {
        $hybridPath =
            BASE_PATH
            . 'app'
            . DIRECTORY_SEPARATOR
            . 'Core'
            . DIRECTORY_SEPARATOR
            . 'Modules'
            . DIRECTORY_SEPARATOR
            . 'Auth'
            . DIRECTORY_SEPARATOR
            . 'Hybrid';

        $loader = app()->getLoader();

        $loader->addPsr4('Hybridauth\\Provider\\', $hybridPath);

        $loader->addClassMap([
            'Hybridauth\\Provider\\Vkontakte' => $hybridPath . DIRECTORY_SEPARATOR . 'Vkontakte.php',
            'Hybridauth\\Provider\\Yandex' => $hybridPath . DIRECTORY_SEPARATOR . 'Yandex.php',
            'Hybridauth\\Provider\\HttpsSteam' => $hybridPath . DIRECTORY_SEPARATOR . 'HttpsSteam.php',
            'Hybridauth\\Provider\\Telegram' => $hybridPath . DIRECTORY_SEPARATOR . 'Telegram.php',
            'Hybridauth\\Provider\\Minecraft' => $hybridPath . DIRECTORY_SEPARATOR . 'Minecraft.php',
            'Hybridauth\\Provider\\GitHub' => $hybridPath . DIRECTORY_SEPARATOR . 'GitHub.php',
            'Hybridauth\\Provider\\GitLab' => $hybridPath . DIRECTORY_SEPARATOR . 'GitLab.php',
            'Hybridauth\\Provider\\Facebook' => $hybridPath . DIRECTORY_SEPARATOR . 'Facebook.php',
            'Hybridauth\\Provider\\Instagram' => $hybridPath . DIRECTORY_SEPARATOR . 'Instagram.php',
            'Hybridauth\\Provider\\LinkedIn' => $hybridPath . DIRECTORY_SEPARATOR . 'LinkedIn.php',
            'Hybridauth\\Provider\\LinkedInOpenID' => $hybridPath . DIRECTORY_SEPARATOR . 'LinkedInOpenID.php',
            'Hybridauth\\Provider\\TwitchTV' => $hybridPath . DIRECTORY_SEPARATOR . 'TwitchTV.php',
            'Hybridauth\\Provider\\Reddit' => $hybridPath . DIRECTORY_SEPARATOR . 'Reddit.php',
            'Hybridauth\\Provider\\Spotify' => $hybridPath . DIRECTORY_SEPARATOR . 'Spotify.php',
            'Hybridauth\\Provider\\YouTube' => $hybridPath . DIRECTORY_SEPARATOR . 'YouTube.php',
            'Hybridauth\\Provider\\Kick' => $hybridPath . DIRECTORY_SEPARATOR . 'Kick.php',
            'Hybridauth\\Provider\\Apple' => $hybridPath . DIRECTORY_SEPARATOR . 'Apple.php',
            'Hybridauth\\Provider\\Google' => $hybridPath . DIRECTORY_SEPARATOR . 'Google.php',
            'Hybridauth\\Provider\\Yahoo' => $hybridPath . DIRECTORY_SEPARATOR . 'Yahoo.php',
        ]);

        $loader->register();
    }

    private function replaceDiscordProvider(): void
    {
        $loader = app()->getLoader();

        $hybridPath =
            BASE_PATH
            . 'app'
            . DIRECTORY_SEPARATOR
            . 'Core'
            . DIRECTORY_SEPARATOR
            . 'Modules'
            . DIRECTORY_SEPARATOR
            . 'Auth'
            . DIRECTORY_SEPARATOR
            . 'Hybrid';

        $loader->addClassMap([
            'Hybridauth\\Provider\\Discord' => $hybridPath . DIRECTORY_SEPARATOR . 'Discord.php',
        ]);

        $loader->register();
    }

    private function initializeHybridAuth(?string $providerName = null, bool $bind = false): void
    {
        $callbackPath = $bind ? "profile/social/bind/{$providerName}" : "social/{$providerName}";
        $callbackUrl = url($callbackPath)->get();
        $providers = $this->registeredProviders;
        $adapter = $providerName === null ? null : $this->normalizeProviderName($providerName);

        if ($adapter !== null && isset($providers[$adapter])) {
            $providers[$adapter] = $this->withGoogleKeysForYouTube($adapter, $providers[$adapter]);
        }

        // Scopes an extension needs are asked when an account is linked, never at a login.
        if ($bind && $adapter !== null && isset($providers[$adapter])) {
            $providers[$adapter] = app(SocialTokens::class)->widen($providers[$adapter], $adapter);
        }

        $this->hybridauth = new Hybridauth(
            [
                'callback' => $callbackUrl,
                'providers' => $providers,
            ],
            null,
            new StorageSession(),
        );
    }
}
