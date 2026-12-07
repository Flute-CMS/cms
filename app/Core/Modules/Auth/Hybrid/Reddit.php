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

class Reddit extends OAuth2
{
    protected $scope = 'identity';

    protected $apiBaseUrl = 'https://oauth.reddit.com/api/v1/';

    protected $authorizeUrl = 'https://www.reddit.com/api/v1/authorize';

    protected $accessTokenUrl = 'https://www.reddit.com/api/v1/access_token';

    protected $apiDocumentation = 'https://github.com/reddit-archive/reddit/wiki/OAuth2';

    protected function initialize(): void
    {
        parent::initialize();

        $this->AuthorizeUrlParameters += ['duration' => 'permanent'];

        $this->tokenExchangeParameters = [
            'client_id' => $this->clientId,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->callback,
        ];

        // Reddit throttles generic user agents and asks each app for its own.
        $userAgent = 'web:' . ( parse_url((string) $this->callback, PHP_URL_HOST) ?: 'flute' ) . ':1.0 (Flute CMS)';

        $this->tokenExchangeHeaders = [
            'Authorization' => 'Basic ' . base64_encode($this->clientId . ':' . $this->clientSecret),
            'User-Agent' => $userAgent,
        ];
        $this->tokenRefreshHeaders = $this->tokenExchangeHeaders;
        $this->apiRequestHeaders['User-Agent'] = $userAgent;
    }

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('me'));

        if (!$data->exists('id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $userProfile = new User\Profile();

        $userProfile->identifier = $data->get('id');
        $userProfile->displayName = $data->get('name');
        $userProfile->profileURL = 'https://www.reddit.com/user/' . $data->get('name') . '/';
        // Reddit escapes `&` in its JSON for old HTML clients.
        $icon = $data->get('icon_img');
        $userProfile->photoURL = is_string($icon) && $icon !== '' ? html_entity_decode($icon) : null;

        return $userProfile;
    }
}
