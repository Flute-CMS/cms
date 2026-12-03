<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Instagram API with Instagram Login. Basic Display, which the vendor adapter uses, was shut down
 * on 2024-12-04; this login admits only professional (business or creator) accounts.
 *
 * @see https://developers.facebook.com/docs/instagram-platform/instagram-api-with-instagram-login/business-login
 */
class Instagram extends OAuth2
{
    public const GRAPH_VERSION = 'v27.0';

    protected $scope = 'instagram_business_basic';

    protected $apiBaseUrl = 'https://graph.instagram.com/' . self::GRAPH_VERSION . '/';

    protected $authorizeUrl = 'https://www.instagram.com/oauth/authorize';

    protected $accessTokenUrl = 'https://api.instagram.com/oauth/access_token';

    protected $apiDocumentation = 'https://developers.facebook.com/docs/instagram-platform/instagram-api-with-instagram-login/get-started';

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('me', 'GET', [
            'fields' => 'user_id,username,name,profile_picture_url',
        ]));

        if (!$data->exists('user_id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $username = (string) $data->get('username');

        $profile = new User\Profile();
        $profile->identifier = $data->get('user_id');
        $profile->displayName = $data->get('name') ?: $username;
        $profile->photoURL = $data->get('profile_picture_url');
        $profile->profileURL = $username !== '' ? 'https://www.instagram.com/' . rawurlencode($username) . '/' : null;

        return $profile;
    }

    protected function initialize(): void
    {
        parent::initialize();

        // Instagram takes the token as a query parameter rather than a header.
        $this->apiRequestParameters['access_token'] = $this->getStoredData('access_token');
    }

    /** The documented answer wraps the token in `data[0]`; a flat answer is accepted too. */
    protected function validateAccessTokenExchange($response)
    {
        $parsed = ( new Data\Parser() )->parse($response);
        if (is_object($parsed) && isset($parsed->data[0]) && is_object($parsed->data[0])) {
            $response = (string) json_encode($parsed->data[0]);
        }

        $collection = parent::validateAccessTokenExchange($response);

        // The short-lived token lasts an hour and the answer does not say so.
        if (!$collection->exists('expires_in')) {
            $this->storeData('expires_in', 3600);
            $this->storeData('expires_at', time() + 3600);
        }

        return $collection;
    }
}
