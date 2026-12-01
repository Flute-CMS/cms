<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Flute\Core\Database\Entities\SocialNetwork;

trait HandlesProviderRegistration
{
    public function registerSocialNetwork(array $config): void
    {
        $socialNetwork = new SocialNetwork();
        $socialNetwork->key = $config['key'];
        $socialNetwork->settings = $this->prepareSettingsPayload($config['key'], $config['settings'] ?? []);
        $socialNetwork->icon = $config['icon'] ?? '';
        $socialNetwork->enabled = $config['enabled'] ?? true;
        $socialNetwork->allowToRegister = $config['allowToRegister'] ?? true;
        $socialNetwork->cooldownTime = $config['cooldownTime'] ?? 0;

        transaction($socialNetwork)->run();

        $this->registerSocial($socialNetwork);
    }

    public function registerSocials(): void
    {
        $providers = cache()->callback(
            'flute.social_networks',
            static fn() => SocialNetwork::findAll(['enabled' => true]),
            3600,
        );

        foreach ($providers as $socialNetwork) {
            $this->registerSocial($socialNetwork);
        }
    }

    public function registerSocial(SocialNetwork $socialNetwork): void
    {
        $this->registeredProviders[$this->normalizeProviderName($socialNetwork->key)] =
            $this->providerConfig($socialNetwork);
    }

    /**
     * @return array{entity: SocialNetwork, ...}
     */
    private function providerConfig(SocialNetwork $socialNetwork): array
    {
        $settings = $this->normalizeSettingsStructure($socialNetwork->key, $socialNetwork->settings);
        $provider = ['enabled' => true, ...$this->mapProviderSettings($socialNetwork->key, $settings)];
        $provider['entity'] = $socialNetwork;

        return $provider;
    }

    public function addSocial(string $key, array $settings, string $icon, bool $enabled = true): SocialNetwork
    {
        $socialNetwork = new SocialNetwork();
        $socialNetwork->key = $key;
        $socialNetwork->settings = $settings;
        $socialNetwork->icon = $icon;
        $socialNetwork->enabled = $enabled;

        transaction($socialNetwork)->run();

        $this->registerSocial($socialNetwork);

        return $socialNetwork;
    }
}
