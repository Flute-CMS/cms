<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Google OpenID Connect. Unlike the vendor adapter, a plain sign-in does not force the consent
 * screen on every login: only a link that asks for API scopes beyond the profile does, because
 * Google hands out a refresh token only when that screen is shown.
 *
 * @see https://developers.google.com/identity/openid-connect/openid-connect
 */
class Google extends OAuth2
{
    private const SIGN_IN_SCOPES = [
        'openid',
        'email',
        'profile',
        'https://www.googleapis.com/auth/userinfo.profile',
        'https://www.googleapis.com/auth/userinfo.email',
    ];

    protected $scope = 'openid profile email';

    protected $apiBaseUrl = 'https://www.googleapis.com/';

    protected $authorizeUrl = 'https://accounts.google.com/o/oauth2/v2/auth';

    protected $accessTokenUrl = 'https://oauth2.googleapis.com/token';

    protected $apiDocumentation = 'https://developers.google.com/identity/openid-connect/openid-connect';

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('https://openidconnect.googleapis.com/v1/userinfo'));

        if (!$data->exists('sub')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $profile = new User\Profile();
        $profile->identifier = $data->get('sub');
        $profile->firstName = $data->get('given_name');
        $profile->lastName = $data->get('family_name');
        $profile->displayName = $data->get('name');
        $profile->photoURL = $data->get('picture');
        $profile->profileURL = $data->get('profile');
        $profile->language = $data->get('locale');
        $profile->email = $data->get('email');
        $verified = $data->get('email_verified');
        $profile->emailVerified = $verified === true || $verified === 'true' ? (string) $profile->email : '';

        return $profile;
    }

    protected function initialize(): void
    {
        parent::initialize();

        $asksApis = array_diff(preg_split('/\s+/', trim((string) $this->scope)) ?: [], self::SIGN_IN_SCOPES) !== [];
        $this->AuthorizeUrlParameters += $asksApis
            ? ['access_type' => 'offline', 'prompt' => 'consent']
            : ['prompt' => 'select_account'];

        if ($this->isRefreshTokenAvailable()) {
            $this->tokenRefreshParameters += [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ];
        }
    }
}
