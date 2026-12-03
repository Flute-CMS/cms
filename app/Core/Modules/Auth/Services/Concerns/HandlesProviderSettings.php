<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Exception;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Resilience\ProxyUrl;

trait HandlesProviderSettings
{
    private function mapProviderSettings(string $providerKey, array $settings): array
    {
        $settings['keys'] = $this->mapProviderKeys($providerKey, $settings['keys'] ?? []);

        // The settings form saves an untouched scope field as '', which Hybridauth would send as no scope at all.
        if (is_string($settings['scope'] ?? null) && trim($settings['scope']) === '') {
            unset($settings['scope']);
        }

        // Sign-in needs the profile only; the vendor default also asks for the mailbox contacts.
        if ($providerKey === 'MicrosoftGraph') {
            $settings['scope'] ??= 'openid profile email offline_access User.Read';
        }

        if ($providerKey === 'Vkontakte') {
            $settings['scope'] ??= 'vkid.personal_info email';
        }

        // X turned OAuth 1.0a off for new apps: a row saved with OAuth 2.0 keys (version 2) goes through
        // the X adapter, older rows keep their API Key and OAuth 1.0a under the same key and links.
        if ($providerKey === 'Twitter' && (string) ( $settings['version'] ?? '' ) === '2') {
            $settings['adapter'] = \Hybridauth\Provider\X::class;
            $settings['scope'] ??= 'tweet.read users.read users.email';
        }

        if ($providerKey === 'Telegram' && empty($settings['proxy'])) {
            $settings['proxy'] = (string) config('app.telegram_proxy', '');
        }

        if (!empty($settings['proxy'])) {
            $settings['curl_options'] = array_replace(
                $settings['curl_options'] ?? [],
                ProxyUrl::curl((string) $settings['proxy']),
            );
        }
        unset($settings['proxy']);

        return $settings;
    }

    /**
     * YouTube runs on a Google OAuth client: without keys of its own it signs in with the Google method's keys.
     *
     * @param array<string, mixed> $provider
     * @return array<string, mixed>
     */
    private function withGoogleKeysForYouTube(string $adapter, array $provider): array
    {
        if ($adapter !== 'YouTube' || !empty($provider['keys']['id'])) {
            return $provider;
        }

        $google = SocialNetwork::findOne(['key' => 'Google'])?->getSettings() ?? [];
        $provider['keys'] = ['id' => $google['id'] ?? '', 'secret' => $google['secret'] ?? ''];

        return $provider;
    }

    private function normalizeProviderName(string $providerName): string
    {
        $lower = strtolower($providerName);
        if ($lower === 'steam') {
            return 'HttpsSteam';
        }

        // Hybridauth has no `Twitch`: its adapter is `TwitchTV`, while the network is saved as Twitch.
        if ($lower === 'twitch') {
            return 'TwitchTV';
        }

        if (isset($this->registeredProviders[$providerName])) {
            return $providerName;
        }

        foreach (array_keys($this->registeredProviders) as $registeredKey) {
            if (strcasecmp($registeredKey, $providerName) === 0) {
                return $registeredKey;
            }
        }

        return $providerName;
    }

    private function prepareSettingsPayload(string $providerKey, array $settings): array
    {
        return $this->normalizeSettingsStructure($providerKey, $settings);
    }

    private function normalizeSettingsStructure(string $providerKey, array $settings): array
    {
        $keys = $settings['keys'] ?? [];

        foreach ($this->nonKeySettingFields as $field) {
            if (isset($keys[$field]) && !isset($settings[$field])) {
                $settings[$field] = $keys[$field];
                unset($keys[$field]);
            }
        }

        foreach (['id', 'key', 'client_id', 'clientId'] as $idField) {
            if (isset($settings[$idField]) && !isset($keys['id'])) {
                $keys['id'] = $settings[$idField];
            }
        }

        foreach (['secret', 'client_secret', 'clientSecret'] as $secretField) {
            if (isset($settings[$secretField]) && !isset($keys['secret'])) {
                $keys['secret'] = $settings[$secretField];
            }
        }

        $settings['keys'] = $keys;

        return $settings;
    }

    private function mapProviderKeys(string $providerKey, array $keys): array
    {
        if ($providerKey === 'Twitter' && isset($keys['id'])) {
            $keys['key'] = $keys['id'];
        }

        if (!isset($keys['id']) && isset($keys['key'])) {
            $keys['id'] = $keys['key'];
        }

        return $keys;
    }

    /**
     * @throws Exception
     */
    private function ensureRegistrationAllowed(array $social): void
    {
        if (!$social['entity']->allowToRegister) {
            throw new Exception(__('def.not_found'));
        }
    }

    private function requiresAdditionalRegistration(): bool
    {
        return config('auth.registration.social_supplement');
    }
}
