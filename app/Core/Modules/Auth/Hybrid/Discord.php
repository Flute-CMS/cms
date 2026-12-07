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
    // SocialTokens::sealOpen() takes this as the grant of links stored before sealing.
    protected $scope = 'identify email role_connections.write';

    // Unversioned requests fall to Discord's default version, not the current one.
    protected $apiBaseUrl = 'https://discord.com/api/v10/';

    protected $authorizeUrl = 'https://discord.com/oauth2/authorize';

    protected $accessTokenUrl = 'https://discord.com/api/oauth2/token';

    protected $apiDocumentation = 'https://docs.discord.com/developers/topics/oauth2';

    public function getUserProfile()
    {
        $response = $this->apiRequest('users/@me');

        $data = new Data\Collection($response);

        if (!$data->exists('id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $displayName = $data->get('global_name') ?: $data->get('username');

        // A migrated account reports discriminator "0", which is not a tag.
        $discriminator = (string) $data->get('discriminator');
        if ($discriminator !== '' && $discriminator !== '0') {
            $displayName .= "#{$discriminator}";
        }

        $userProfile = new User\Profile();

        $userProfile->identifier = $data->get('id');
        $userProfile->displayName = $displayName;
        $userProfile->email = $data->get('email');
        $userProfile->profileURL = 'https://discord.com/users/' . $userProfile->identifier;
        // The display name is free text; the unique handle stays with the link.
        $userProfile->data = ['username' => $data->get('username')];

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
