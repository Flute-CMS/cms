<?php

declare(strict_types = 1);

/*!
 * Hybridauth
 * https://hybridauth.github.io | https://github.com/hybridauth/hybridauth
 *  (c) 2017 Hybridauth authors | https://hybridauth.github.io/license.html
 */

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OpenID;
use Hybridauth\Data;
use Hybridauth\Exception\AuthorizationDeniedException;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\Thirdparty\OpenID\LightOpenID;
use Hybridauth\User\Profile;
use SimpleXMLElement;
use Throwable;

/**
 * Steam OpenID provider adapter.
 */
class HttpsSteam extends OpenID
{
    protected $openidIdentifier = 'https://steamcommunity.com/openid';

    protected $apiDocumentation = 'https://steamcommunity.com/dev';

    private const OPENID_NS = 'http://specs.openid.net/auth/2.0';

    private const OP_ENDPOINT = 'https://steamcommunity.com/openid/login';

    private const REQUIRED_SIGNED = [
        'op_endpoint',
        'claimed_id',
        'identity',
        'return_to',
        'response_nonce',
        'assoc_handle',
    ];

    /**
     * The stock client guesses the realm scheme from the request, which behind a TLS-terminating proxy is http while return_to is https; Steam then refuses with "realm and return_to do not match".
     */
    protected function initialize(): void
    {
        $callback = (string) $this->callback;
        $port = parse_url($callback, PHP_URL_PORT);
        $realm =
            ( parse_url($callback, PHP_URL_SCHEME) ?: 'https' )
            . '://'
            . parse_url($callback, PHP_URL_HOST)
            . ( $port ? ':' . $port : '' );

        $this->openIdClient = new LightOpenID($realm, null);
    }

    /**
     * OpenID 2.0 has no `state`: pin the round trip to this session with a nonce in return_to, or a captured Steam assertion can bind or log in a victim (login CSRF).
     */
    protected function authenticateBegin(): void
    {
        $state = bin2hex(random_bytes(16));
        $this->storage->set($this->providerId . '.openid_state', $state);
        $this->callback .= ( str_contains((string) $this->callback, '?') ? '&' : '?' ) . 'fs_state=' . $state;

        parent::authenticateBegin();
    }

    public function authenticateFinish(): void
    {
        $expected = $this->storage->get($this->providerId . '.openid_state');
        $this->storage->delete($this->providerId . '.openid_state');
        $given = $_GET['fs_state'] ?? null;

        if (!self::stateMatches($expected, $given)) {
            throw new UnexpectedApiResponseException('Invalid OpenID state.');
        }

        $client = $this->openIdClient;

        if (!$client instanceof LightOpenID) {
            throw new UnexpectedApiResponseException('OpenID client is not initialized.');
        }

        $data = (array) $client->data;

        if (( $data['openid_mode'] ?? null ) === 'cancel') {
            throw new AuthorizationDeniedException('User has cancelled the authentication.');
        }

        // The stock OpenID client discovers the verifier from claimed_id, so a forged assertion picks the server that vouches for it.
        $steamId = self::steamIdFromAssertion($data, (string) $client->returnUrl);

        if ($steamId === null || !$this->verifiedBySteam($data)) {
            throw new UnexpectedApiResponseException('Invalid response received.');
        }

        $userProfile = new Profile();
        $userProfile->identifier = $steamId;

        $apiKey = $this->resolveApiKey();
        // Both lookups may fail; keep the base profile instead of iterating an undefined $result.
        $result = [];

        if ($apiKey) {
            try {
                $result = $this->getUserProfileWebAPI($apiKey, $userProfile->identifier);
            } catch (Throwable $e) {
                logs()->error($e);
            }
        }

        if (empty($result['photoURL'])) {
            try {
                $result = $this->getUserProfileLegacyAPI($userProfile->identifier);
            } catch (Throwable $e) {
                logs()->error($e);
            }
        }

        foreach ($result as $k => $v) {
            $userProfile->$k = $v ?: $userProfile->$k;
        }

        // @phpstan-ignore argument.type (Hybridauth stores the profile object here itself; the interface types it as string)
        $this->storage->set($this->providerId . '.user', $userProfile);
    }

    /**
     * @param array<mixed> $data
     */
    public static function steamIdFromAssertion(array $data, string $returnUrl): ?string
    {
        $claimedId = $data['openid_claimed_id'] ?? null;

        if (
            ( $data['openid_ns'] ?? null ) !== self::OPENID_NS
            || ( $data['openid_mode'] ?? null ) !== 'id_res'
            || ( $data['openid_op_endpoint'] ?? null ) !== self::OP_ENDPOINT
            || ( $data['openid_return_to'] ?? null ) !== $returnUrl
            || !is_string($claimedId)
            || ( $data['openid_identity'] ?? null ) !== $claimedId
            || !is_string($data['openid_signed'] ?? null)
            || !is_string($data['openid_sig'] ?? null)
            || !is_string($data['openid_assoc_handle'] ?? null)
            || preg_match('#^https://steamcommunity\.com/openid/id/(\d{17})\z#', $claimedId, $match) !== 1
        ) {
            return null;
        }

        $signed = explode(',', $data['openid_signed']);

        return array_diff(self::REQUIRED_SIGNED, $signed) === [] ? $match[1] : null;
    }

    /**
     * @param array<mixed> $data
     */
    private function verifiedBySteam(array $data): bool
    {
        $params = [
            'openid.ns' => self::OPENID_NS,
            'openid.assoc_handle' => $data['openid_assoc_handle'],
            'openid.signed' => $data['openid_signed'],
            'openid.sig' => $data['openid_sig'],
        ];

        foreach (explode(',', (string) $data['openid_signed']) as $field) {
            $value = $data['openid_' . str_replace('.', '_', $field)] ?? null;

            if (!is_string($value)) {
                return false;
            }

            $params['openid.' . $field] = $value;
        }

        $params['openid.mode'] = 'check_authentication';

        try {
            $response = (string) $this->httpClient->request(self::OP_ENDPOINT, 'POST', $params);
        } catch (Throwable $e) {
            logs()->error($e);

            return false;
        }

        return (
            (int) $this->httpClient->getResponseHttpCode() === 200
            && preg_match('/^is_valid\s*:\s*true\s*$/m', $response) === 1
        );
    }

    public static function stateMatches(mixed $expected, mixed $given): bool
    {
        return is_string($expected) && $expected !== '' && is_string($given) && hash_equals($expected, $given);
    }

    /**
     * Profile via the site's shared Steam client, so sign-ins share its daily budget. Empty when Steam gives nothing; the caller then reads the public page.
     *
     * @param mixed $apiKey unused: the shared client holds the key
     * @return array<string, string>
     */
    public function getUserProfileWebAPI(mixed $apiKey, string $steam64): array
    {
        $steam = steam();
        // A sign-in is the moment to pick up a new name or avatar; the old answer stays as the fallback.
        $steam->refresh('summary', $steam64);
        $player = $steam->summary($steam64);

        if ($player === null) {
            return [];
        }

        return [
            'displayName' => (string) ( $player['personaname'] ?? '' ),
            'firstName' => (string) ( $player['realname'] ?? '' ),
            'photoURL' => (string) ( $player['avatarfull'] ?? '' ),
            'profileURL' => (string) ( $player['profileurl'] ?? '' ),
            'country' => (string) ( $player['loccountrycode'] ?? '' ),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getUserProfileLegacyAPI(string $steam64): array
    {
        libxml_use_internal_errors(false);

        $apiUrl = 'https://steamcommunity.com/profiles/' . $steam64 . '/?xml=1';

        $response = $this->httpClient->request($apiUrl);

        $data = new SimpleXMLElement($response);

        $data = new Data\Collection($data);

        $userProfile = [];

        $userProfile['displayName'] = (string) $data->get('steamID');
        $userProfile['firstName'] = (string) $data->get('realname');
        $userProfile['photoURL'] = (string) $data->get('avatarFull');
        $userProfile['description'] = (string) $data->get('summary');
        $userProfile['region'] = (string) $data->get('location');
        $userProfile['profileURL'] = (string) $data->get('customURL')
            ? 'https://steamcommunity.com/id/' . (string) $data->get('customURL')
            : 'https://steamcommunity.com/profiles/' . $steam64;

        return $userProfile;
    }

    protected function resolveApiKey(): ?string
    {
        $key = config('app.steam_api');
        if ($key) {
            return $key;
        }

        $keys = (array) $this->config->get('keys');
        if (!empty($keys['secret'])) {
            return $keys['secret'];
        }

        foreach (['secret', 'apikey', 'api_key'] as $field) {
            $candidate = $this->config->get($field);
            if (!empty($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
