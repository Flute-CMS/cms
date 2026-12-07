<?php

declare(strict_types = 1);

namespace Hybridauth\Provider;

use Flute\Core\Modules\Auth\Services\Support\IdTokenJwt;
use Hybridauth\Adapter\OAuth2;
use Hybridauth\Exception\AuthorizationDeniedException;
use Hybridauth\Exception\InvalidAccessTokenException;
use Hybridauth\Exception\InvalidApplicationCredentialsException;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Sign in with Apple on OpenSSL alone (the vendor adapter needs firebase/php-jwt and phpseclib).
 *
 * Config keys: id = Services ID, team_id, key_id, secret = the .p8 private key. The client secret
 * is an ES256 JWT built from them on every request, so it never expires; a secret that already is
 * a JWT (older setups) is sent as is.
 *
 * @see https://developer.apple.com/documentation/accountorganizationaldatasharing/creating-a-client-secret
 */
class Apple extends OAuth2
{
    public const ISSUER = 'https://appleid.apple.com';

    private const SECRET_LIFETIME = 3600;

    protected $scope = 'name email';

    protected $apiBaseUrl = 'https://appleid.apple.com/auth/';

    protected $authorizeUrl = 'https://appleid.apple.com/auth/authorize';

    protected $accessTokenUrl = 'https://appleid.apple.com/auth/token';

    protected $apiDocumentation = 'https://developer.apple.com/documentation/signinwithapplerestapi';

    public function getUserProfile()
    {
        $claims = $this->getStoredData('id_token_claims');
        if (!is_array($claims) || empty($claims['sub'])) {
            throw new UnexpectedApiResponseException('Provider API returned an unexpected response.');
        }

        $profile = new User\Profile();
        $profile->identifier = (string) $claims['sub'];
        $profile->email = is_string($claims['email'] ?? null) ? $claims['email'] : null;
        // Apple sends the flag either as a string or as a Boolean.
        $verified = $claims['email_verified'] ?? false;
        $profile->emailVerified =
            $profile->email !== null && ( $verified === true || $verified === 'true' ) ? $profile->email : '';

        // The name comes once, on the first authorization, as a `user` field next to the code.
        $user = json_decode(
            (string) $this->filterInput(
                ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST' ? INPUT_POST : INPUT_GET,
                'user',
            ),
            true,
        );
        $name = is_array($user) && is_array($user['name'] ?? null) ? $user['name'] : [];
        $profile->firstName = is_string($name['firstName'] ?? null) ? $name['firstName'] : null;
        $profile->lastName = is_string($name['lastName'] ?? null) ? $name['lastName'] : null;
        // Every later sign-in comes without a name, and registration needs one.
        $profile->displayName = trim($profile->firstName . ' ' . $profile->lastName) ?: strstr(
            (string) $profile->email,
            '@',
            true,
        )
        ?: 'Apple ' . substr($profile->identifier, 0, 6);

        return $profile;
    }

    protected function configure(): void
    {
        $keys = (array) $this->config->get('keys');
        $keys['secret'] = $this->clientSecretFrom($keys);
        $this->config->set('keys', $keys);

        parent::configure();
    }

    protected function initialize(): void
    {
        parent::initialize();

        // Apple answers with a POST whenever a scope is asked.
        $this->AuthorizeUrlParameters['response_mode'] = 'form_post';
    }

    protected function getAuthorizeUrl($parameters = [])
    {
        $nonce = bin2hex(random_bytes(16));
        $this->storeData('nonce', $nonce);
        $this->AuthorizeUrlParameters['nonce'] = $nonce;

        // Apple rejects `+` for a space in the query; any literal `+` is already sent as %2B.
        return str_replace('+', '%20', parent::getAuthorizeUrl($parameters));
    }

    // Apple's only error here is the user pressing Cancel; Hybridauth would report it as a broken setup.
    protected function authenticateCheckError(): void
    {
        if ($this->filterInput(INPUT_GET, 'error') === 'user_cancelled_authorize') {
            throw new AuthorizationDeniedException('The user cancelled Sign in with Apple.');
        }

        parent::authenticateCheckError();
    }

    protected function validateAccessTokenExchange($response)
    {
        $collection = parent::validateAccessTokenExchange($response);

        $idToken = $collection->get('id_token');
        if (!is_string($idToken) || $idToken === '') {
            throw new InvalidAccessTokenException('Provider returned no id_token.');
        }

        $claims = IdTokenJwt::verify(
            $idToken,
            (string) $this->httpClient->request($this->apiBaseUrl . 'keys'),
            self::ISSUER,
            (string) $this->clientId,
        );

        // Binds the token to the browser that started this sign-in. Apple leaves the claim out on
        // platforms without anti-replay support and then says so with nonce_supported = false.
        $nonce = $this->getStoredData('nonce');
        $this->deleteStoredData('nonce');
        $supported = $claims['nonce_supported'] ?? true;
        $required = isset($claims['nonce']) || $supported === true || $supported === 'true';
        if ($required && ( !is_string($nonce) || !hash_equals($nonce, (string) ( $claims['nonce'] ?? '' )) )) {
            throw new InvalidAccessTokenException('id_token nonce mismatch.');
        }

        $this->storeData('id_token_claims', $claims);

        return $collection;
    }

    /**
     * @param array<string, mixed> $keys
     * @throws InvalidApplicationCredentialsException
     */
    private function clientSecretFrom(array $keys): string
    {
        $secret = trim((string) ( $keys['secret'] ?? '' ));
        $teamId = trim((string) ( $keys['team_id'] ?? '' ));
        $keyId = trim((string) ( $keys['key_id'] ?? '' ));
        $servicesId = trim((string) ( $keys['id'] ?? '' ));

        if ($teamId === '' && $keyId === '' && str_starts_with($secret, 'eyJ')) {
            return $secret;
        }
        if ($secret === '' || $teamId === '' || $keyId === '' || $servicesId === '') {
            throw new InvalidApplicationCredentialsException(
                'Sign in with Apple needs the Services ID, Team ID, Key ID and the private key.',
            );
        }

        try {
            return IdTokenJwt::signEs256(
                [
                    'iss' => $teamId,
                    'iat' => time(),
                    'exp' => time() + self::SECRET_LIFETIME,
                    'aud' => self::ISSUER,
                    'sub' => $servicesId,
                ],
                $keyId,
                self::pem($secret),
            );
        } catch (InvalidAccessTokenException $e) {
            throw new InvalidApplicationCredentialsException('Apple private key: ' . $e->getMessage());
        }
    }

    /** A key pasted into a one-line field loses its line breaks; OpenSSL needs them back. */
    public static function pem(string $key): string
    {
        $body = preg_replace('/-----[A-Z ]+-----|\s+/', '', $key) ?? '';

        return "-----BEGIN PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PRIVATE KEY-----\n";
    }
}
