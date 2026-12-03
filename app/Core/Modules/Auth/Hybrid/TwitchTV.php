<?php

declare(strict_types = 1);

/*!
 * Hybridauth
 * https://hybridauth.github.io | https://github.com/hybridauth/hybridauth
 *  (c) 2017 Hybridauth authors | https://hybridauth.github.io/license.html
 */

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Twitch through Helix `users`: OpenID userinfo answers with `sub` alone unless every claim is asked for,
 * and has no login to build the channel link from.
 */
class TwitchTV extends OAuth2
{
    protected $scope = 'user:read:email';

    protected $apiBaseUrl = 'https://api.twitch.tv/helix/';

    protected $authorizeUrl = 'https://id.twitch.tv/oauth2/authorize';

    protected $accessTokenUrl = 'https://id.twitch.tv/oauth2/token';

    protected $apiDocumentation = 'https://dev.twitch.tv/docs/api/reference/users#get-users';

    protected function initialize(): void
    {
        parent::initialize();

        $this->apiRequestHeaders['Client-Id'] = $this->clientId;

        if ($this->isRefreshTokenAvailable()) {
            $this->tokenRefreshParameters += [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ];
        }
    }

    public function getUserProfile()
    {
        $response = $this->apiRequest('users');
        $data = new Data\Collection($response->data[0] ?? null);

        if (!$data->exists('id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $userProfile = new User\Profile();

        $userProfile->identifier = $data->get('id');
        $userProfile->displayName = $data->get('display_name') ?: $data->get('login');
        $userProfile->photoURL = $data->get('profile_image_url');
        $userProfile->profileURL = 'https://www.twitch.tv/' . $data->get('login');
        // Helix returns the address only once the user has verified it.
        $userProfile->email = $data->get('email');
        $userProfile->emailVerified = $data->get('email');

        return $userProfile;
    }
}
