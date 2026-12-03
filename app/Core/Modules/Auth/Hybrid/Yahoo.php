<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Sign In With Yahoo (OpenID Connect). The app needs the OpenID Connect permissions
 * Email and Profile ticked, otherwise Yahoo refuses the scopes asked here.
 *
 * @see https://developer.yahoo.com/sign-in-with-yahoo/
 */
class Yahoo extends OAuth2
{
    protected $scope = 'openid profile email';

    protected $apiBaseUrl = 'https://api.login.yahoo.com/openid/v1/';

    protected $authorizeUrl = 'https://api.login.yahoo.com/oauth2/request_auth';

    protected $accessTokenUrl = 'https://api.login.yahoo.com/oauth2/get_token';

    protected $apiDocumentation = 'https://developer.yahoo.com/sign-in-with-yahoo/';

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
        $profile->displayName = $data->get('name') ?: $data->get('nickname');
        $profile->language = $data->get('locale');
        $profile->email = $data->get('email');
        $verified = $data->get('email_verified');
        $profile->emailVerified = $verified === true || $verified === 'true' ? (string) $profile->email : '';

        $images = $data->filter('profile_images');
        $size = 'image' . ( $this->config->get('photo_size') ?: '192' );
        $profile->photoURL = $images->get($size) ?: $data->get('picture');

        return $profile;
    }

    protected function initialize(): void
    {
        parent::initialize();

        $this->tokenExchangeHeaders = [
            'Authorization' => 'Basic ' . base64_encode($this->clientId . ':' . $this->clientSecret),
        ];
        $this->tokenRefreshHeaders = $this->tokenExchangeHeaders;
    }
}
