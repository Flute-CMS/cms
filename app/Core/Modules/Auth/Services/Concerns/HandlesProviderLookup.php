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

        // The providers come from the cache, and an entity read back from it is unknown to the ORM: linked to a new
        // account it would be inserted again (duplicate key). The one handed out here is the ORM's own.
        $entity = $this->registeredProviders[$key]['entity'];
        if (isset($entity->id) && !orm()->getHeap()->has($entity)) {
            $this->registeredProviders[$key]['entity'] = SocialNetwork::findByPK($entity->id) ?? $entity;
        }

        return $this->registeredProviders[$key];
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
