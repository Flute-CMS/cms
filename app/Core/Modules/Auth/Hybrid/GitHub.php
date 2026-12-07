<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;
use Throwable;

/**
 * GitHub OAuth App. The e-mail comes from /user/emails even when the profile shows a public one:
 * only that list says whether the address is verified.
 *
 * @see https://docs.github.com/en/apps/oauth-apps/building-oauth-apps/authorizing-oauth-apps
 */
class GitHub extends OAuth2
{
    protected $scope = 'user:email';

    protected $apiBaseUrl = 'https://api.github.com/';

    protected $authorizeUrl = 'https://github.com/login/oauth/authorize';

    protected $accessTokenUrl = 'https://github.com/login/oauth/access_token';

    protected $apiDocumentation = 'https://docs.github.com/en/rest/users/users#get-the-authenticated-user';

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('user'));

        if (!$data->exists('id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $profile = new User\Profile();
        $profile->identifier = $data->get('id');
        $profile->displayName = $data->get('name') ?: $data->get('login');
        $profile->description = $data->get('bio');
        $profile->photoURL = $data->get('avatar_url');
        $profile->profileURL = $data->get('html_url');
        $profile->email = $data->get('email');
        $profile->webSiteURL = $data->get('blog');
        $profile->region = $data->get('location');

        try {
            $this->applyPrimaryEmail($profile);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — without the user:email scope the list is refused; the address is optional for sign-in.
        }

        return $profile;
    }

    protected function initialize(): void
    {
        parent::initialize();

        $this->apiRequestHeaders += ['Accept' => 'application/vnd.github+json'];
    }

    private function applyPrimaryEmail(User\Profile $profile): void
    {
        foreach ((array) $this->apiRequest('user/emails') as $item) {
            if (!is_object($item) || empty($item->primary) || !isset($item->email)) {
                continue;
            }

            $profile->email = (string) $item->email;
            $profile->emailVerified = !empty($item->verified) ? $profile->email : '';

            return;
        }
    }
}
