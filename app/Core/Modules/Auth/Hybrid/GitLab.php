<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\InvalidApplicationCredentialsException;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * GitLab through OpenID Connect, on gitlab.com or a self-managed server (`keys.base_url`).
 * The vendor adapter calls the long-removed API v3 and asks for full `api` access.
 *
 * @see https://docs.gitlab.com/integration/openid_connect_provider/
 */
class GitLab extends OAuth2
{
    public const DEFAULT_BASE_URL = 'https://gitlab.com';

    protected $scope = 'openid profile email';

    protected $apiBaseUrl = self::DEFAULT_BASE_URL . '/';

    protected $authorizeUrl = self::DEFAULT_BASE_URL . '/oauth/authorize';

    protected $accessTokenUrl = self::DEFAULT_BASE_URL . '/oauth/token';

    protected $apiDocumentation = 'https://docs.gitlab.com/api/oauth2/';

    /** The server address with no trailing slash, or null when it is not an https URL. */
    public static function normalizeBaseUrl(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);

        if (
            !is_array($parts)
            || ( $parts['scheme'] ?? '' ) !== 'https'
            || empty($parts['host'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || isset($parts['user'])
        ) {
            return null;
        }

        return $url;
    }

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('oauth/userinfo'));

        if (!$data->exists('sub')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $profile = new User\Profile();
        $profile->identifier = $data->get('sub');
        $profile->displayName = $data->get('name') ?: $data->get('nickname');
        $profile->photoURL = $data->get('picture');
        $profile->profileURL = $data->get('profile');
        $profile->webSiteURL = $data->get('website');
        $profile->email = $data->get('email');
        $profile->emailVerified = $data->get('email_verified') ? (string) $profile->email : '';

        return $profile;
    }

    protected function configure(): void
    {
        parent::configure();

        $configured = (string) $this->config->filter('keys')->get('base_url');
        if ($configured === '') {
            return;
        }

        $base = self::normalizeBaseUrl($configured);
        if ($base === null) {
            throw new InvalidApplicationCredentialsException('GitLab address must be an https URL.');
        }

        $this->apiBaseUrl = $base . '/';
        $this->authorizeUrl = $base . '/oauth/authorize';
        $this->accessTokenUrl = $base . '/oauth/token';
    }
}
