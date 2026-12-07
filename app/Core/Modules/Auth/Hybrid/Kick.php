<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Kick OAuth 2.1: authorization code with a required S256 PKCE challenge.
 */
class Kick extends OAuth2
{
    protected $scope = 'user:read';

    protected $apiBaseUrl = 'https://api.kick.com/public/v1/';

    protected $authorizeUrl = 'https://id.kick.com/oauth/authorize';

    protected $accessTokenUrl = 'https://id.kick.com/oauth/token';

    protected $apiDocumentation = 'https://docs.kick.com/getting-started/generating-tokens-oauth2-flow';

    public function getUserProfile()
    {
        $response = $this->apiRequest('users');

        $data = new Data\Collection($response);
        $user = new Data\Collection(( $data->get('data') ?: [] )[0] ?? null);

        if (!$user->exists('user_id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $userProfile = new User\Profile();
        $userProfile->identifier = (string) $user->get('user_id');
        $userProfile->displayName = $user->get('name');
        // Kick does not say the address is confirmed, so it never becomes emailVerified.
        $userProfile->email = $user->get('email');
        $userProfile->photoURL = $user->get('profile_picture');
        $userProfile->profileURL = 'https://kick.com/' . rawurlencode((string) $user->get('name'));

        return $userProfile;
    }

    protected function initialize(): void
    {
        parent::initialize();

        $this->tokenExchangeHeaders = [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ];

        if ($this->isRefreshTokenAvailable()) {
            $this->tokenRefreshParameters += [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ];
        }
    }

    protected function getAuthorizeUrl($parameters = [])
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->storeData('pkce_code_verifier', $verifier);

        $this->AuthorizeUrlParameters['code_challenge'] = rtrim(
            strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'),
            '=',
        );
        $this->AuthorizeUrlParameters['code_challenge_method'] = 'S256';

        return parent::getAuthorizeUrl($parameters);
    }

    protected function exchangeCodeForAccessToken($code)
    {
        $this->tokenExchangeParameters['code_verifier'] = (string) $this->getStoredData('pkce_code_verifier');
        $this->deleteStoredData('pkce_code_verifier');

        return parent::exchangeCodeForAccessToken($code);
    }
}
