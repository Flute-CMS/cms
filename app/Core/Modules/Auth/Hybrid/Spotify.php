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

class Spotify extends OAuth2
{
    protected $scope = 'user-read-email';

    protected $apiBaseUrl = 'https://api.spotify.com/v1/';

    protected $authorizeUrl = 'https://accounts.spotify.com/authorize';

    protected $accessTokenUrl = 'https://accounts.spotify.com/api/token';

    protected $apiDocumentation = 'https://developer.spotify.com/documentation/web-api/reference/get-current-users-profile';

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('me'));

        if (!$data->exists('id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $userProfile = new User\Profile();

        // `account_id` is the newer stable id, but links already saved hold `id`.
        $userProfile->identifier = $data->get('id');
        $userProfile->displayName = $data->get('display_name') ?: $data->get('id');
        $userProfile->profileURL = $data->filter('external_urls')->get('spotify');
        $userProfile->photoURL = $data->get('images')[0]->url ?? null;
        // Spotify does not verify the address (and no longer sends it to development-mode apps), so it never counts as verified.
        $userProfile->email = $data->get('email');

        return $userProfile;
    }
}
