<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Exceptions\SocialNotFoundException;
use Hybridauth\Adapter\OAuth1;
use Hybridauth\Adapter\OAuth2;

trait HandlesProviderLookup
{
    /**
     * @return array<string, array{entity: SocialNetwork, ...}>
     */
    public function getAll(bool $onlyAllowed = true): array
    {
        return $onlyAllowed ? $this->getAllowedProviders() : $this->registeredProviders;
    }

    /**
     * @return array<string, array{entity: SocialNetwork, ...}>
     */
    public function getAllProviders(bool $onlyAllowed = true): array
    {
        return $this->getAll($onlyAllowed);
    }

    public function isEmpty(): bool
    {
        return empty($this->registeredProviders);
    }

    public function toDisplay(): array
    {
        $result = [];

        foreach ($this->getAll() as $provider) {
            $key = $provider['entity']->key;
            if ($key === 'HttpsSteam') {
                $result['Steam'] = $provider['entity']->icon;
            } else {
                $result[$key] = $provider['entity']->icon;
            }
        }

        return $result;
    }

    /**
     * @throws SocialNotFoundException
     * @return array{entity: SocialNetwork, ...}
     */
    public function retrieveSocialNetwork(string $socialNetworkName): array
    {
        $key = isset($this->registeredProviders[$socialNetworkName]) ? $socialNetworkName : null;
        foreach ($key === null ? array_keys($this->registeredProviders) : [] as $candidate) {
            if (strcasecmp((string) $candidate, $socialNetworkName) === 0) {
                $key = $candidate;
                break;
            }
        }
        if ($key === null) {
            throw new SocialNotFoundException($socialNetworkName);
        }

        $this->registeredProviders[$key]['entity'] = $this->managedSocialNetwork(
            $this->registeredProviders[$key]['entity'],
        );

        return $this->registeredProviders[$key];
    }

    /**
     * The providers come from the cache, and an entity read back from it is unknown to the ORM: linked to a new
     * account it would be inserted again (duplicate primary key). The one returned here is the ORM's own.
     */
    private function managedSocialNetwork(SocialNetwork $socialNetwork): SocialNetwork
    {
        if (!isset($socialNetwork->id) || orm()->getHeap()->has($socialNetwork)) {
            return $socialNetwork;
        }

        return SocialNetwork::findByPK($socialNetwork->id) ?? $socialNetwork;
    }

    /**
     * An OAuth provider saved without its app id fails before the provider page opens, so it is not offered.
     */
    public function hasAppKeys(string $providerKey): bool
    {
        $adapter = $this->normalizeProviderName($providerKey);
        $provider = $this->registeredProviders[$adapter] ?? null;
        if ($provider === null) {
            return false;
        }

        $class = is_string($provider['adapter'] ?? null) ? $provider['adapter'] : 'Hybridauth\\Provider\\' . $adapter;
        if (!is_a($class, OAuth2::class, true) && !is_a($class, OAuth1::class, true)) {
            return true;
        }

        $keys = $this->withGoogleKeysForYouTube($adapter, $provider)['keys'] ?? [];

        return !empty($keys['id']) || !empty($keys['key']);
    }

    /**
     * @return array<string, array{entity: SocialNetwork, ...}>
     */
    protected function getAllowedProviders(): array
    {
        $result = [];

        foreach ($this->registeredProviders as $key => $provider) {
            if ($provider['entity']->allowToRegister === true && $this->hasAppKeys($key)) {
                $result[$key] = $provider;
            }
        }

        return $result;
    }
}
