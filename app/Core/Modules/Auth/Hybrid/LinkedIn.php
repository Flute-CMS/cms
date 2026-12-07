<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Sign In with LinkedIn using OpenID Connect. The old product (r_liteprofile, r_emailaddress) was
 * deprecated on 2023-08-01. `sub` is the member's person id, the same id the old /v2/me returned,
 * so accounts linked under the old flow keep their links.
 *
 * @see https://learn.microsoft.com/en-us/linkedin/consumer/integrations/self-serve/sign-in-with-linkedin-v2
 */
class LinkedIn extends OAuth2
{
    protected $scope = 'openid profile email';

    protected $apiBaseUrl = 'https://api.linkedin.com/v2/';

    protected $authorizeUrl = 'https://www.linkedin.com/oauth/v2/authorization';

    protected $accessTokenUrl = 'https://www.linkedin.com/oauth/v2/accessToken';

    protected $apiDocumentation = 'https://learn.microsoft.com/en-us/linkedin/consumer/integrations/self-serve/sign-in-with-linkedin-v2';

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('userinfo'));

        if (!$data->exists('sub')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $profile = new User\Profile();
        $profile->identifier = $data->get('sub');
        $profile->firstName = $data->get('given_name');
        $profile->lastName = $data->get('family_name');
        $profile->displayName = $data->get('name') ?: trim($profile->firstName . ' ' . $profile->lastName);
        $profile->photoURL = $data->get('picture');
        $profile->email = $data->get('email');
        // The vendor adapter stored the boolean here, which the site would then take for the address.
        $profile->emailVerified = $data->get('email_verified') === true ? (string) $profile->email : '';

        return $profile;
    }
}
