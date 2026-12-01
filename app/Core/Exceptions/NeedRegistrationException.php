<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use Exception;
use Flute\Core\Database\Entities\SocialNetwork;
use Hybridauth\User\Profile;

class NeedRegistrationException extends Exception
{
    protected Profile $profile;

    protected SocialNetwork $socialNetwork;

    public function __construct(Profile $profile, SocialNetwork $socialNetwork)
    {
        $this->profile = $profile;
        $this->socialNetwork = $socialNetwork;
        parent::__construct('Registration is required to finish the social login.');
    }

    public function getProfile(): Profile
    {
        return $this->profile;
    }

    public function getSocialNetwork(): SocialNetwork
    {
        return $this->socialNetwork;
    }
}
