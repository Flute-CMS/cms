<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Facebook Login on a pinned Graph API version. The vendor adapter stays on v8.0, which Meta no longer
 * serves, and carries page, feed and friends calls a sign-in never makes.
 *
 * @see https://developers.facebook.com/docs/facebook-login/guides/advanced/manual-flow
 * @see https://developers.facebook.com/docs/graph-api/changelog
 */
class Facebook extends OAuth2
{
    public const GRAPH_VERSION = 'v27.0';

    protected $scope = 'email public_profile';

    protected $apiBaseUrl = 'https://graph.facebook.com/' . self::GRAPH_VERSION . '/';

    protected $authorizeUrl = 'https://www.facebook.com/' . self::GRAPH_VERSION . '/dialog/oauth';

    protected $accessTokenUrl = 'https://graph.facebook.com/' . self::GRAPH_VERSION . '/oauth/access_token';

    protected $apiDocumentation = 'https://developers.facebook.com/docs/facebook-login/overview';

    public function getUserProfile()
    {
        $data = new Data\Collection($this->apiRequest('me', 'GET', [
            'fields' => 'id,name,first_name,last_name,email',
            // Signed with the app secret, so the call also passes when the app requires the proof.
            'appsecret_proof' => hash_hmac(
                'sha256',
                (string) $this->getStoredData('access_token'),
                (string) $this->clientSecret,
            ),
        ]));

        if (!$data->exists('id')) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $profile = new User\Profile();
        $profile->identifier = $data->get('id');
        $profile->displayName = $data->get('name');
        $profile->firstName = $data->get('first_name');
        $profile->lastName = $data->get('last_name');
        // No profile link: `link` needs the user_link permission (App Review), and an app-scoped id has no public page.
        $profile->photoURL =
            $this->apiBaseUrl . rawurlencode((string) $profile->identifier) . '/picture?width=200&height=200';
        // Graph returns only a valid primary address of the account.
        $profile->email = $data->get('email');
        $profile->emailVerified = (string) $profile->email;

        return $profile;
    }
}
