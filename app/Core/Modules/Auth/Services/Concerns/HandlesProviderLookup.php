<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Exceptions\SocialNotFoundException;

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
        if (isset($this->registeredProviders[$socialNetworkName])) {
            return $this->registeredProviders[$socialNetworkName];
        }

        foreach ($this->registeredProviders as $key => $provider) {
            if (strcasecmp($key, $socialNetworkName) === 0) {
                return $provider;
            }
        }

        throw new SocialNotFoundException($socialNetworkName);
    }

    /**
     * @return array<string, array{entity: SocialNetwork, ...}>
     */
    protected function getAllowedProviders(): array
    {
        $result = [];

        foreach ($this->registeredProviders as $key => $provider) {
            if ($provider['entity']->allowToRegister === true) {
                $result[$key] = $provider;
            }
        }

        return $result;
    }
}
