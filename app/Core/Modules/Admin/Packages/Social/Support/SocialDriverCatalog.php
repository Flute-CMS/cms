<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Support;

use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Database\Entities\SocialNetwork;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Driver catalog: static driver data plus the pure logic that shapes settings__* into the persisted settings.
 */
final class SocialDriverCatalog
{
    /** Never sent back to the browser; an empty post keeps the stored value. */
    public const SECRET_FIELDS = ['secret', 'service_token', 'token'];

    /** @var list<string> Setting fields that live at the settings root (not under keys). */
    public array $nonKeySettingFields = ['scope', 'fields', 'display', 'version', 'service_token', 'proxy'];

    /** @var array<string, string> driver key => icon path */
    public array $driverIcons = [
        'Steam' => 'si.brands.steam',
        'HttpsSteam' => 'si.brands.steam',
        'Discord' => 'si.brands.discord',
        'Telegram' => 'si.brands.telegram',
        'Minecraft' => 'fontawesome.brands.xbox',
        'Twitch' => 'si.brands.twitch',
        'TwitchTV' => 'si.brands.twitch',
        'Twitter' => 'si.brands.x',
        'YouTube' => 'si.brands.youtube',
        'Kick' => 'si.brands.kick',
        'GitHub' => 'si.brands.github',
        'GitLab' => 'si.brands.gitlab',
        'Google' => 'si.brands.google',
        'Apple' => 'si.brands.apple',
        'Facebook' => 'si.brands.facebook',
        'LinkedIn' => 'fontawesome.brands.linkedin',
        'LinkedInOpenID' => 'fontawesome.brands.linkedin',
        'Vkontakte' => 'fontawesome.brands.vk',
        'Yandex' => 'fontawesome.brands.yandex',
        'MicrosoftGraph' => 'fontawesome.brands.microsoft',
        'WindowsLive' => 'fontawesome.brands.microsoft',
        'Spotify' => 'si.brands.spotify',
        'Reddit' => 'si.brands.reddit',
        'Patreon' => 'si.brands.patreon',
        'Instagram' => 'si.brands.instagram',
        'Yahoo' => 'fontawesome.brands.yahoo',
        'Amazon' => 'fontawesome.brands.amazon',
        'BitBucket' => 'fontawesome.brands.bitbucket',
        'Blizzard' => 'fontawesome.brands.battle-net',
        'BlizzardEU' => 'fontawesome.brands.battle-net',
        'BlizzardAPAC' => 'fontawesome.brands.battle-net',
        'DeviantArt' => 'fontawesome.brands.deviantart',
        'Disqus' => 'fontawesome.brands.discourse',
        'Dribbble' => 'fontawesome.brands.dribbble',
        'Dropbox' => 'fontawesome.brands.dropbox',
        'Foursquare' => 'fontawesome.brands.foursquare',
        'Mastodon' => 'fontawesome.brands.mastodon',
        'Medium' => 'fontawesome.brands.medium',
        'ORCID' => 'fontawesome.brands.orcid',
        'Paypal' => 'fontawesome.brands.paypal',
        'PaypalOpenID' => 'fontawesome.brands.paypal',
        'Pinterest' => 'fontawesome.brands.pinterest',
        'QQ' => 'fontawesome.brands.qq',
        'Slack' => 'fontawesome.brands.slack',
        'StackExchange' => 'fontawesome.brands.stack-exchange',
        'StackExchangeOpenID' => 'fontawesome.brands.stack-exchange',
        'Strava' => 'fontawesome.brands.strava',
        'Tumblr' => 'fontawesome.brands.tumblr',
        'WeChat' => 'fontawesome.brands.weixin',
        'WeChatChina' => 'fontawesome.brands.weixin',
        'WordPress' => 'fontawesome.brands.wordpress',
    ];

    /** @var array<string, string> First-class supported drivers (key => key). */
    public array $supportedDrivers = [
        'Steam' => 'Steam',
        'Discord' => 'Discord',
        'Telegram' => 'Telegram',
        'Minecraft' => 'Minecraft',
        'Twitch' => 'Twitch',
        'Twitter' => 'Twitter',
        'YouTube' => 'YouTube',
        'Kick' => 'Kick',
        'GitHub' => 'GitHub',
        'GitLab' => 'GitLab',
        'Google' => 'Google',
        'Apple' => 'Apple',
        'Facebook' => 'Facebook',
        'LinkedIn' => 'LinkedIn',
        'Vkontakte' => 'Vkontakte',
        'Yandex' => 'Yandex',
        'MicrosoftGraph' => 'MicrosoftGraph',
        'Spotify' => 'Spotify',
        'Reddit' => 'Reddit',
        'Patreon' => 'Patreon',
        'Yahoo' => 'Yahoo',
    ];

    /**
     * Providers shown as cards, each linking to its developer console; others come via Other provider.
     * @var array<string, string> driver key => developer console URL
     */
    public array $featured = [
        'Steam' => 'https://steamcommunity.com/dev/apikey',
        'Discord' => 'https://discord.com/developers/applications',
        'Telegram' => 'https://t.me/BotFather',
        'Google' => 'https://console.developers.google.com/auth/clients',
        'Twitch' => 'https://dev.twitch.tv/console/apps',
        'YouTube' => 'https://console.cloud.google.com/apis/library?filter=category:youtube',
        'Kick' => 'https://kick.com/settings/developer',
        'Twitter' => 'https://console.x.com',
        'GitHub' => 'https://github.com/settings/developers',
        'Vkontakte' => 'https://id.vk.ru/about/business/go',
        'Yandex' => 'https://oauth.yandex.ru/client/new/id/',
    ];

    /**
     * Developer consoles of providers that are not featured cards, for the setup guide's button.
     * @var array<string, string> driver key => developer console URL
     */
    public array $consoles = [
        'Apple' => 'https://developer.apple.com/account/resources/identifiers/list/serviceId',
        'MicrosoftGraph' => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
        'Yahoo' => 'https://developer.yahoo.com/apps/',
        'GitLab' => 'https://gitlab.com/-/user_settings/applications',
        'Facebook' => 'https://developers.facebook.com/apps/',
        'Instagram' => 'https://developers.facebook.com/apps/',
        'LinkedIn' => 'https://www.linkedin.com/developers/apps',
        'Minecraft' => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
        'Reddit' => 'https://www.reddit.com/prefs/apps',
        'Patreon' => 'https://www.patreon.com/portal/registration/register-clients',
        'Spotify' => 'https://developer.spotify.com/dashboard',
    ];

    public function consoleFor(string $driverKey): ?string
    {
        return $this->featured[$driverKey] ?? $this->consoles[$driverKey] ?? null;
    }

    /** Display names where the driver key is not what people call it. */
    public function labelFor(string $driverKey): string
    {
        return match ($driverKey) {
            'Vkontakte' => 'VK',
            'HttpsSteam' => 'Steam',
            'MicrosoftGraph' => 'Microsoft',
            'TwitchTV' => 'Twitch',
            'Twitter' => 'X (Twitter)',
            'WindowsLive' => 'Microsoft (Windows Live)',
            'Paypal' => 'PayPal',
            'LinkedInOpenID' => 'LinkedIn',
            default => $driverKey,
        };
    }

    /** VK ID signs a public app in with PKCE alone; its keys are never sent. */
    public function needsSecret(string $driverKey): bool
    {
        return $driverKey !== 'Vkontakte';
    }

    /** YouTube signs in through a Google OAuth client, so the Google method's keys serve it until it has its own. */
    public function borrowsGoogleKeys(string $driverKey): bool
    {
        if ($driverKey !== 'YouTube') {
            return false;
        }

        return trim((string) ( SocialNetwork::findOne(['key' => 'Google'])?->getSettings()['id'] ?? '' )) !== '';
    }

    /**
     * X gives new apps OAuth 2.0 only: a Twitter row created now, or given another client id, holds OAuth 2.0 keys.
     * Old rows keep OAuth 1.0a until their keys change (HandlesProviderSettings routes version 2 to the X adapter).
     *
     * @param array<string, mixed> $stored the row's settings before this save, [] for a new row
     */
    public function switchesToOAuth2(string $driverKey, array $stored, string $postedId): bool
    {
        return $driverKey === 'Twitter' && ( $stored === [] || (string) ( $stored['keys']['id'] ?? '' ) !== $postedId );
    }

    public function iconFor(string $driverKey): string
    {
        return $this->driverIcons[$driverKey] ?? 'sl.linear.global';
    }

    /**
     * Every known driver key (first-class supported + discovered Hybridauth), as
     * a value => label map ready for a select.
     *
     * @return array<string, string>
     */
    public function allDrivers(): array
    {
        return array_merge($this->supportedDrivers, $this->getAllAvailableDrivers());
    }

    /**
     * Discover Hybridauth\Provider classes (cached).
     *
     * @return array<string, string>
     */
    public function getAllAvailableDrivers(): array
    {
        return cache()->callback(
            'available_social_drivers',
            function (): array {
                $namespaceMap = app()->getLoader()->getPrefixesPsr4();
                $result = [];

                foreach ($namespaceMap as $namespace => $paths) {
                    if (!str_starts_with($namespace, 'Hybridauth\\')) {
                        continue;
                    }

                    foreach ($paths as $path) {
                        $fullPath = realpath($path);
                        if ($fullPath && is_dir($fullPath)) {
                            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fullPath));
                            foreach ($files as $file) {
                                if ($file->isFile() && $file->getExtension() === 'php') {
                                    $class =
                                        $namespace
                                        . str_replace('/', '\\', substr($file->getPathname(), strlen($fullPath), -4));
                                    $ex = explode('\\', $class);
                                    $driver = $ex[array_key_last($ex)];

                                    if (
                                        Str::startsWith($class, 'Hybridauth\Provider')
                                        && !Str::contains($class, array_merge(
                                            // The X adapter is reached through the Twitter method.
                                            ['\\Discord', 'HttpsSteam', 'StorageSession', 'Provider\\X'],
                                            array_keys($this->supportedDrivers),
                                        ))
                                    ) {
                                        $result[$driver] = $driver;
                                    }
                                }
                            }
                        }
                    }
                }

                $namespaces = array_keys(app()->getLoader()->getClassMap());
                foreach ($namespaces as $item) {
                    if (Str::startsWith($item, "Hybridauth\\Provider")) {
                        $ex = explode('\\', $item);
                        $driver = $ex[array_key_last($ex)];
                        $result[$driver] = $driver;
                    }
                }

                return $result;
            },
            3600,
        );
    }

    /**
     * Available (not-yet-registered) drivers for the create/edit form. In edit
     * mode the currently-edited key stays available.
     *
     * @param list<string> $registeredKeys
     * @return array<string, string>
     */
    public function availableDrivers(array $registeredKeys, ?string $currentKey = null): array
    {
        $all = $this->allDrivers();

        foreach ($registeredKeys as $key) {
            if ($key === $currentKey) {
                continue;
            }
            // A row under an older key (TwitchTV) already is its network.
            unset($all[$key], $all[SocialAccounts::canonical($key)]);
        }
        // Not sign-in methods: the HTTP client class and the Steam twin sharing Steam's row; TwitchTV is the adapter behind Twitch.
        unset($all['Curl'], $all['HttpsSteam'], $all['TwitchTV']);
        // Microsoft shut the Live Connect API down in 2018 (MicrosoftGraph replaces it); a saved row stays editable.
        if ($currentKey !== 'WindowsLive') {
            unset($all['WindowsLive']);
        }
        // LinkedIn already signs in through OpenID Connect; a row saved under the old twin key stays editable.
        if ($currentKey !== 'LinkedInOpenID') {
            unset($all['LinkedInOpenID']);
        }

        return array_map($this->labelFor(...), array_combine(array_keys($all), array_keys($all)));
    }

    /**
     * @param array<string, mixed> $input posted payload (settings__* keys)
     * @param array<string, mixed> $stored flattened stored settings
     * @return array<string, mixed>
     */
    public function keepStoredSecrets(array $input, array $stored): array
    {
        foreach (self::SECRET_FIELDS as $field) {
            $posted = $input['settings__' . $field] ?? '';
            $kept = $stored[$field] ?? '';
            if (( !is_string($posted) || trim($posted) === '' ) && is_scalar($kept) && (string) $kept !== '') {
                $input['settings__' . $field] = $kept;
            }
        }

        return $input;
    }

    /**
     * Flat posted payload to persisted settings: non-key fields at the root, the rest under keys.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function extractSettingsFromRequest(array $data): array
    {
        $settings = ['keys' => []];

        foreach ($data as $key => $value) {
            if (!Str::startsWith($key, 'settings__')) {
                continue;
            }

            $settingKey = Str::after($key, 'settings__');

            if (in_array($settingKey, $this->nonKeySettingFields, true)) {
                $settings[$settingKey] = $value;
            } else {
                $settings['keys'][$settingKey] = $value;
            }
        }

        return $settings;
    }
}
