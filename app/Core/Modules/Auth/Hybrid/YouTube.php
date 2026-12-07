<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Flute\Core\Exceptions\SocialBindException;
use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Google OAuth 2.0 sign-in where the identity is the account's YouTube channel, not the Google account.
 */
class YouTube extends OAuth2
{
    protected $scope = 'https://www.googleapis.com/auth/youtube.readonly';

    protected $apiBaseUrl = 'https://www.googleapis.com/youtube/v3/';

    protected $authorizeUrl = 'https://accounts.google.com/o/oauth2/v2/auth';

    protected $accessTokenUrl = 'https://oauth2.googleapis.com/token';

    protected $apiDocumentation = 'https://developers.google.com/youtube/v3/docs/channels/list';

    public function getUserProfile()
    {
        $response = $this->apiRequest('channels', 'GET', ['part' => 'snippet', 'mine' => 'true']);

        $data = new Data\Collection($response);

        if (!$data->exists('kind')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $channel = new Data\Collection(( $data->get('items') ?: [] )[0] ?? null);

        if (!$channel->exists('id')) {
            // The stored token would keep this adapter connected: a retry with another Google account must start over.
            $this->disconnect();

            throw new SocialBindException(__('auth.errors.youtube_no_channel'));
        }

        $snippet = $channel->filter('snippet');
        $thumbnails = $snippet->filter('thumbnails');

        $userProfile = new User\Profile();
        $userProfile->identifier = $channel->get('id');
        $userProfile->displayName = $snippet->get('title');
        $userProfile->description = $snippet->get('description');
        $thumbnail = static fn(string $size): mixed => $thumbnails->filter($size)->get('url');
        $userProfile->photoURL = $thumbnail('high') ?: $thumbnail('medium') ?: $thumbnail('default');
        $userProfile->profileURL = 'https://www.youtube.com/channel/' . $userProfile->identifier;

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
