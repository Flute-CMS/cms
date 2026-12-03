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

class Discord extends OAuth2
{
    protected $scope = 'identify email role_connections.write';

    protected $apiBaseUrl = 'https://discord.com/api/';

    protected $authorizeUrl = 'https://discord.com/api/oauth2/authorize';

    protected $accessTokenUrl = 'https://discord.com/api/oauth2/token';

    protected $apiDocumentation = 'https://discord.com/developers/docs/topics/oauth2';

    public function getUserProfile()
    {
        $response = $this->apiRequest('users/@me');

        $data = new Data\Collection($response);

        if (!$data->exists('id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $displayName = $data->get('username') ?: $data->get('login');

        $discriminator = $data->get('discriminator');
        if ($discriminator) {
            $displayName .= "#{$discriminator}";
        }

        $userProfile = new User\Profile();

        $userProfile->identifier = $data->get('id');
        $userProfile->displayName = $displayName;
        $userProfile->email = $data->get('email');
        $userProfile->profileURL = 'https://discord.com/users/' . $userProfile->identifier;

        if ($data->get('verified')) {
            $userProfile->emailVerified = $data->get('email');
        }

        if ($data->get('avatar')) {
            $userProfile->photoURL = 'https://cdn.discordapp.com/avatars/';
            $userProfile->photoURL .= $data->get('id') . '/' . $data->get('avatar') . '.png';
        }

        if ($data->get('banner')) {
            $existingData = $userProfile->data;
            $existingData['bannerURL'] =
                'https://cdn.discordapp.com/banners/'
                . $data->get('id')
                . '/'
                . $data->get('banner')
                . '.png?size=1024';
            $userProfile->data = $existingData;
        }

        return $userProfile;
    }

    protected function initialize(): void
    {
        parent::initialize();

        if ($this->isRefreshTokenAvailable()) {
            $this->tokenRefreshParameters += [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ];
        }
    }
}
