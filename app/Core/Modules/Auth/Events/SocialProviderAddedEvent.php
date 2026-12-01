<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Events;

class SocialProviderAddedEvent
{
    public const NAME = 'flute.social_provider_added';

    private object $socialNetwork;

    private ?object $user;

    public function __construct(object $socialNetwork, ?object $user = null)
    {
        $this->socialNetwork = $socialNetwork;
        $this->user = $user;
    }

    public function getSocialNetwork(): object
    {
        return $this->socialNetwork;
    }

    public function getUser(): ?object
    {
        return $this->user;
    }
}
